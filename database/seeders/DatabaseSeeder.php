<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\SubscriptionType;
use App\Models\Account;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Create system accounts
        Account::create([
            'name' => 'System Revenue',
            'type' => AccountType::Revenue,
        ]);

        Account::create([
            'name' => 'System Cash/Reserve',
            'type' => AccountType::Asset,
        ]);

        // 2. Create a default user
        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // 3. Subscribe the user to a Pro plan (this automatically creates
        //    their wallet account and funds it with 500,000 tokens via the ledger)
        $subscriptionService = app(SubscriptionService::class);
        $subscriptionService->subscribe($user, SubscriptionType::Pro);
    }
}
