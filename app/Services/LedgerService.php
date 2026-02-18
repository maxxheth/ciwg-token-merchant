<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LedgerService
{
    /**
     * Record a double-entry transaction with cryptographic hash chaining.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function recordTransaction(
        string $debitAccountId,
        string $creditAccountId,
        int $amount,
        string $description,
        array $metadata = [],
    ): Transaction {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Transaction amount must be positive.');
        }

        return DB::transaction(function () use ($debitAccountId, $creditAccountId, $amount, $description, $metadata) {
            // Lock the latest transaction row to prevent concurrent hash chain corruption
            /** @var Transaction|null $latestTransaction */
            $latestTransaction = Transaction::query()
                ->lockForUpdate()
                ->orderByDesc('posted_at')
                ->orderByDesc('created_at')
                ->first();

            $previousHash = $latestTransaction?->hash;
            $postedAt = now();
            $nonce = random_int(0, PHP_INT_MAX);
            $transactionId = (string) Str::uuid();

            // Build the journal entries data
            $entries = [
                ['account_id' => $debitAccountId, 'amount' => $amount],
                ['account_id' => $creditAccountId, 'amount' => -$amount],
            ];

            // Validate double-entry: debits + credits must equal zero
            $sum = array_sum(array_column($entries, 'amount'));
            if ($sum !== 0) {
                throw new \RuntimeException("Double-entry validation failed: entries sum to {$sum}, expected 0.");
            }

            // Calculate the SHA-256 hash
            $hashPayload = implode('|', [
                $previousHash ?? 'GENESIS',
                $postedAt->toIso8601String(),
                $transactionId,
                json_encode($entries),
                (string) $nonce,
            ]);
            $hash = hash('sha256', $hashPayload);

            // Create the transaction record
            $transaction = new Transaction;
            $transaction->id = $transactionId;
            $transaction->description = $description;
            $transaction->posted_at = $postedAt;
            $transaction->hash = $hash;
            $transaction->previous_hash = $previousHash;
            $transaction->nonce = $nonce;
            $transaction->metadata = $metadata;
            $transaction->save();

            // Create journal entries
            foreach ($entries as $entry) {
                JournalEntry::create([
                    'transaction_id' => $transaction->id,
                    'account_id' => $entry['account_id'],
                    'amount' => $entry['amount'],
                ]);
            }

            return $transaction->load('journalEntries');
        });
    }

    /**
     * Verify the integrity of the entire hash chain.
     *
     * @return array{status: string, valid_count: int, total_count: int, broken_at: string|null}
     */
    public function verifyChain(): array
    {
        $transactions = Transaction::query()
            ->with('journalEntries')
            ->orderBy('posted_at')
            ->orderBy('created_at')
            ->get();

        $previousHash = null;
        $validCount = 0;

        foreach ($transactions as $transaction) {
            // Verify previous_hash linkage
            if ($transaction->previous_hash !== $previousHash) {
                return [
                    'status' => 'compromised',
                    'valid_count' => $validCount,
                    'total_count' => $transactions->count(),
                    'broken_at' => $transaction->id,
                ];
            }

            // Recalculate the hash
            $entries = $transaction->journalEntries
                ->map(fn (JournalEntry $entry): array => [
                    'account_id' => $entry->account_id,
                    'amount' => $entry->amount,
                ])
                ->values()
                ->toArray();

            $hashPayload = implode('|', [
                $previousHash ?? 'GENESIS',
                $transaction->posted_at->toIso8601String(),
                $transaction->id,
                json_encode($entries),
                (string) $transaction->nonce,
            ]);
            $expectedHash = hash('sha256', $hashPayload);

            if ($transaction->hash !== $expectedHash) {
                return [
                    'status' => 'compromised',
                    'valid_count' => $validCount,
                    'total_count' => $transactions->count(),
                    'broken_at' => $transaction->id,
                ];
            }

            $previousHash = $transaction->hash;
            $validCount++;
        }

        return [
            'status' => 'healthy',
            'valid_count' => $validCount,
            'total_count' => $transactions->count(),
            'broken_at' => null,
        ];
    }

    /**
     * Get the current balance for an account.
     */
    public function getBalance(string $accountId): int
    {
        return (int) JournalEntry::where('account_id', $accountId)->sum('amount');
    }
}
