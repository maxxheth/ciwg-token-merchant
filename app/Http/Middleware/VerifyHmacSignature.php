<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyHmacSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $clientKey = $request->header('X-Client-Key');
        $timestamp = $request->header('X-Timestamp');
        $signature = $request->header('X-Signature');

        // Verify all required headers are present
        if (! $clientKey || ! $timestamp || ! $signature) {
            return response()->json([
                'error' => 'Missing required HMAC headers: X-Client-Key, X-Timestamp, X-Signature',
            ], 401);
        }

        // Replay protection: reject timestamps older than 60 seconds
        $requestTime = (int) $timestamp;
        $currentTime = time();
        if (abs($currentTime - $requestTime) > 60) {
            return response()->json([
                'error' => 'Request timestamp expired. Must be within 60 seconds.',
            ], 401);
        }

        // Look up the API client
        $client = ApiClient::where('key', $clientKey)->first();
        if (! $client || ! $client->active) {
            return response()->json([
                'error' => 'Invalid or inactive API client.',
            ], 401);
        }

        // Calculate expected signature: HMAC-SHA256(method + path + timestamp + body, secret)
        $payload = implode('|', [
            $request->method(),
            '/'.$request->path(),
            $timestamp,
            $request->getContent(),
        ]);
        $expectedSignature = hash_hmac('sha256', $payload, $client->secret);

        if (! hash_equals($expectedSignature, $signature)) {
            return response()->json([
                'error' => 'Invalid HMAC signature.',
            ], 401);
        }

        // Attach the client to the request for downstream use
        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
