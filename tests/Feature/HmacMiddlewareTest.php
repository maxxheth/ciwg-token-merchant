<?php

use App\Models\ApiClient;

function generateHmacHeaders(string $method, string $path, string $body, string $key, string $secret): array
{
    $timestamp = (string) time();
    $payload = implode('|', [$method, $path, $timestamp, $body]);
    $signature = hash_hmac('sha256', $payload, $secret);

    return [
        'X-Client-Key' => $key,
        'X-Timestamp' => $timestamp,
        'X-Signature' => $signature,
    ];
}

test('valid hmac signature passes middleware', function () {
    $client = ApiClient::factory()->create();
    $path = '/api/ledger/integrity';

    $headers = generateHmacHeaders('GET', $path, '', $client->key, $client->secret);

    $this->getJson($path, $headers)->assertOk();
});

test('missing headers returns 401', function () {
    $this->getJson('/api/ledger/integrity')->assertUnauthorized();
});

test('invalid signature returns 401', function () {
    $client = ApiClient::factory()->create();

    $headers = [
        'X-Client-Key' => $client->key,
        'X-Timestamp' => (string) time(),
        'X-Signature' => 'invalid_signature',
    ];

    $this->getJson('/api/ledger/integrity', $headers)->assertUnauthorized();
});

test('expired timestamp returns 401', function () {
    $client = ApiClient::factory()->create();
    $expiredTimestamp = (string) (time() - 120);

    $payload = implode('|', ['GET', '/api/ledger/integrity', $expiredTimestamp, '']);
    $signature = hash_hmac('sha256', $payload, $client->secret);

    $headers = [
        'X-Client-Key' => $client->key,
        'X-Timestamp' => $expiredTimestamp,
        'X-Signature' => $signature,
    ];

    $this->getJson('/api/ledger/integrity', $headers)->assertUnauthorized();
});

test('inactive client returns 401', function () {
    $client = ApiClient::factory()->inactive()->create();

    $headers = generateHmacHeaders('GET', '/api/ledger/integrity', '', $client->key, $client->secret);

    $this->getJson('/api/ledger/integrity', $headers)->assertUnauthorized();
});

test('unknown client key returns 401', function () {
    $headers = [
        'X-Client-Key' => 'nonexistent_key',
        'X-Timestamp' => (string) time(),
        'X-Signature' => 'some_signature',
    ];

    $this->getJson('/api/ledger/integrity', $headers)->assertUnauthorized();
});
