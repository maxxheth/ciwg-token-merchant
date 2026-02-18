<?php

use App\Enums\AccountType;
use App\Enums\SubscriptionStatus;
use App\Enums\SubscriptionType;
use App\Models\Account;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\SubscriptionService;

beforeEach(function () {
    Account::create([
        'name' => 'System Revenue',
        'type' => AccountType::Revenue,
    ]);

    Account::create([
        'name' => 'System Cash/Reserve',
        'type' => AccountType::Asset,
    ]);

    $this->user = User::factory()->create();
    $this->subscriptionService = app(SubscriptionService::class);
});

test('subscribing creates a subscription and funds wallet with correct token count', function () {
    $subscription = $this->subscriptionService->subscribe($this->user, SubscriptionType::Pro);

    expect($subscription->type)->toBe(SubscriptionType::Pro);
    expect($subscription->status)->toBe(SubscriptionStatus::Active);
    expect($subscription->ends_at->isFuture())->toBeTrue();

    // Verify wallet was funded
    $wallet = $this->user->walletAccount;
    $ledger = app(LedgerService::class);

    expect($wallet)->not->toBeNull();
    expect($ledger->getBalance($wallet->id))->toBe(500_000);
});

test('basic plan funds wallet with 50000 tokens', function () {
    $this->subscriptionService->subscribe($this->user, SubscriptionType::Basic);

    $wallet = $this->user->walletAccount;
    $ledger = app(LedgerService::class);

    expect($ledger->getBalance($wallet->id))->toBe(50_000);
});

test('pro plan funds wallet with 500000 tokens', function () {
    $this->subscriptionService->subscribe($this->user, SubscriptionType::Pro);

    $wallet = $this->user->walletAccount;
    $ledger = app(LedgerService::class);

    expect($ledger->getBalance($wallet->id))->toBe(500_000);
});

test('cancelling a subscription sets status to cancelled', function () {
    $subscription = $this->subscriptionService->subscribe($this->user, SubscriptionType::Basic);

    $this->subscriptionService->cancel($subscription);

    expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Cancelled);
});

test('subscribing cancels existing active subscription', function () {
    $first = $this->subscriptionService->subscribe($this->user, SubscriptionType::Basic);
    $second = $this->subscriptionService->subscribe($this->user, SubscriptionType::Pro);

    expect($first->fresh()->status)->toBe(SubscriptionStatus::Cancelled);
    expect($second->status)->toBe(SubscriptionStatus::Active);
});

test('subscription creates a ledger transaction', function () {
    $this->subscriptionService->subscribe($this->user, SubscriptionType::Pro);

    $this->assertDatabaseCount('transactions', 1);
    $this->assertDatabaseCount('journal_entries', 2);
});
