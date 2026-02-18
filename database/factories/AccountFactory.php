<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Models\Account;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    protected $model = Account::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'type' => fake()->randomElement(AccountType::cases()),
            'user_id' => null,
        ];
    }

    public function asset(): static
    {
        return $this->state(fn (): array => [
            'type' => AccountType::Asset,
        ]);
    }

    public function revenue(): static
    {
        return $this->state(fn (): array => [
            'type' => AccountType::Revenue,
        ]);
    }
}
