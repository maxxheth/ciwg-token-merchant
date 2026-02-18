<?php

use App\Enums\AccountType;
use App\Enums\SubscriptionType;
use App\Models\Account;
use App\Models\User;
use App\Services\SubscriptionService;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard renders with ledger props when user has subscription', function () {
    // Set up system accounts
    Account::create(['name' => 'System Revenue', 'type' => AccountType::Revenue]);
    Account::create(['name' => 'System Cash/Reserve', 'type' => AccountType::Asset]);

    $user = User::factory()->create();

    // Subscribe the user
    $subscriptionService = app(SubscriptionService::class);
    $subscriptionService->subscribe($user, SubscriptionType::Pro);

    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('dashboard')
        ->has('walletBalance')
        ->has('subscription')
        ->has('transactions')
        ->has('chainStatus')
        ->where('walletBalance', 500_000)
        ->where('subscription.type', 'pro')
        ->where('chainStatus.status', 'healthy')
    );
});

test('dashboard shows zero balance for user without subscription', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('dashboard')
        ->where('walletBalance', 0)
        ->where('subscription', null)
    );
});