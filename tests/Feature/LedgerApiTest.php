<?php

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\ApiClient;
use App\Services\LedgerService;

function apiHmacHeaders(string $method, string $path, string $body, string $key, string $secret): array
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

beforeEach(function () {
    $this->client = ApiClient::factory()->create();

    $this->walletAccount = Account::create([
        'name' => 'API Test Wallet',
        'type' => AccountType::Asset,
    ]);

    $this->revenueAccount = Account::create([
        'name' => 'API Test Revenue',
        'type' => AccountType::Revenue,
    ]);
});

test('POST /api/ledger/transaction records a transaction', function () {
    app(LedgerService::class)->recordTransaction(
        $this->walletAccount->id,
        $this->revenueAccount->id,
        10000,
        'Initial funding',
    );

    $path = '/api/ledger/transaction';
    $bodyArray = [
        'debit_account_id' => $this->revenueAccount->id,
        'credit_account_id' => $this->walletAccount->id,
        'amount' => 500,
        'description' => 'API usage',
    ];
    $body = json_encode($bodyArray);

    $headers = apiHmacHeaders('POST', $path, $body, $this->client->key, $this->client->secret);
    $headers['Content-Type'] = 'application/json';

    $this->call('POST', $path, [], [], [], $this->transformHeadersToServerVars($headers), $body)
        ->assertCreated();
});

test('GET /api/ledger/balance returns correct balance', function () {
    app(LedgerService::class)->recordTransaction(
        $this->walletAccount->id,
        $this->revenueAccount->id,
        5000,
        'Fund for balance test',
    );

    $path = "/api/ledger/balance/{$this->walletAccount->id}";
    $headers = apiHmacHeaders('GET', $path, '', $this->client->key, $this->client->secret);

    $this->getJson($path, $headers)
        ->assertOk()
        ->assertJson([
            'account_id' => $this->walletAccount->id,
            'balance' => 5000,
        ]);
});

test('GET /api/ledger/integrity returns healthy status', function () {
    $path = '/api/ledger/integrity';
    $headers = apiHmacHeaders('GET', $path, '', $this->client->key, $this->client->secret);

    $this->getJson($path, $headers)
        ->assertOk()
        ->assertJson(['status' => 'healthy']);
});
