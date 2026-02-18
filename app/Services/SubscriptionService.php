<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\SubscriptionStatus;
use App\Enums\SubscriptionType;
use App\Models\Account;
use App\Models\Subscription;
use App\Models\User;

class SubscriptionService
{
    public function __construct(
        public LedgerService $ledger,
    ) {}

    /**
     * Subscribe a user to a plan. Creates their wallet if needed,
     * then records a ledger transaction to fund it.
     */
    public function subscribe(User $user, SubscriptionType $type): Subscription
    {
        // Cancel any existing active subscription
        $existing = $user->activeSubscription();
        if ($existing) {
            $this->cancel($existing);
        }

        // Resolve or create user wallet account
        $wallet = $this->resolveWalletAccount($user);

        // Resolve the system revenue account
        $systemRevenue = Account::query()
            ->where('name', 'System Revenue')
            ->where('type', AccountType::Revenue)
            ->firstOrFail();

        // Create the subscription record
        $subscription = Subscription::create([
            'user_id' => $user->id,
            'type' => $type,
            'status' => SubscriptionStatus::Active,
            'started_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        // Fund the user's wallet via the ledger (Debit Wallet, Credit Revenue)
        $tokenAmount = $type->tokenAllowance();
        $this->ledger->recordTransaction(
            debitAccountId: $wallet->id,
            creditAccountId: $systemRevenue->id,
            amount: $tokenAmount,
            description: "Subscription activated: {$type->label()} plan ({$tokenAmount} tokens)",
            metadata: [
                'subscription_id' => $subscription->id,
                'plan' => $type->value,
                'tokens' => $tokenAmount,
            ],
        );

        return $subscription;
    }

    /**
     * Cancel a subscription.
     */
    public function cancel(Subscription $subscription): void
    {
        $subscription->update([
            'status' => SubscriptionStatus::Cancelled,
        ]);
    }

    /**
     * Resolve or create a user's wallet account.
     */
    public function resolveWalletAccount(User $user): Account
    {
        /** @var Account */
        return Account::firstOrCreate(
            [
                'user_id' => $user->id,
                'type' => AccountType::Asset,
            ],
            [
                'name' => "User Wallet: {$user->name}",
            ],
        );
    }
}
