<?php

namespace App\Http\Controllers;

use App\Enums\AccountType;
use App\Http\Requests\SimulateUsageRequest;
use App\Models\Account;
use App\Services\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LedgerController extends Controller
{
    public function __construct(
        public LedgerService $ledger,
    ) {}

    /**
     * Simulate AI token usage: debit user wallet, credit system revenue.
     */
    public function store(SimulateUsageRequest $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $wallet = $user->walletAccount;
        if (! $wallet) {
            return back()->withErrors(['tokens_to_spend' => 'No wallet account found. Please purchase a subscription first.']);
        }

        $tokensToSpend = (int) $request->validated('tokens_to_spend');
        $currentBalance = $this->ledger->getBalance($wallet->id);

        if ($tokensToSpend > $currentBalance) {
            return back()->withErrors(['tokens_to_spend' => "Insufficient balance. You have {$currentBalance} tokens available."]);
        }

        // Find system revenue account
        $systemRevenue = Account::query()
            ->where('type', AccountType::Revenue)
            ->where('name', 'System Revenue')
            ->firstOrFail();

        // Record usage: Debit Revenue (tokens leave wallet), Credit Wallet
        // From user perspective: wallet goes down, revenue goes up
        // In double-entry: Credit (negative) the wallet, Debit (positive) revenue
        $this->ledger->recordTransaction(
            debitAccountId: $systemRevenue->id,
            creditAccountId: $wallet->id,
            amount: $tokensToSpend,
            description: "AI Token Usage: {$tokensToSpend} tokens consumed",
            metadata: [
                'user_id' => $user->id,
                'type' => 'usage',
            ],
        );

        return back()->with('success', "Successfully consumed {$tokensToSpend} tokens.");
    }
}
