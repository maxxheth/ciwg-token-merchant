<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\LedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LedgerApiController extends Controller
{
    public function __construct(
        public LedgerService $ledger,
    ) {}

    /**
     * Record a token usage transaction via the API.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'debit_account_id' => ['required', 'uuid', 'exists:accounts,id'],
            'credit_account_id' => ['required', 'uuid', 'exists:accounts,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:255'],
        ]);

        $transaction = $this->ledger->recordTransaction(
            debitAccountId: $validated['debit_account_id'],
            creditAccountId: $validated['credit_account_id'],
            amount: (int) $validated['amount'],
            description: $validated['description'],
        );

        return response()->json([
            'message' => 'Transaction recorded successfully.',
            'transaction' => $transaction,
        ], 201);
    }

    /**
     * Get the current balance for an account.
     */
    public function balance(Account $account): JsonResponse
    {
        return response()->json([
            'account_id' => $account->id,
            'account_name' => $account->name,
            'balance' => $this->ledger->getBalance($account->id),
        ]);
    }

    /**
     * Verify the integrity of the hash chain.
     */
    public function integrity(): JsonResponse
    {
        $result = $this->ledger->verifyChain();

        return response()->json($result);
    }
}
