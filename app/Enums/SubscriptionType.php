<?php

namespace App\Enums;

enum SubscriptionType: string
{
    case Basic = 'basic';
    case Pro = 'pro';

    /**
     * Get the token allowance for this subscription tier.
     */
    public function tokenAllowance(): int
    {
        return match ($this) {
            self::Basic => 50_000,
            self::Pro => 500_000,
        };
    }

    /**
     * Get a human-readable label for this subscription tier.
     */
    public function label(): string
    {
        return match ($this) {
            self::Basic => 'Basic',
            self::Pro => 'Pro',
        };
    }
}
