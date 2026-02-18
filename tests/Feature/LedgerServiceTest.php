<?php

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Services\LedgerService;

beforeEach(function () {
    $this->ledger = app(LedgerService::class);

    $this->debitAccount = Account::create([
        'name' => 'Test Wallet',
        'type' => AccountType::Asset,
    ]);

    $this->creditAccount = Account::create([
        'name' => 'Test Revenue',
        'type' => AccountType::Revenue,
    ]);
});

test('recordTransaction creates two journal entries that sum to zero', function () {
    $transaction = $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        1000,
        'Test transaction',
    );

    expect($transaction->journalEntries)->toHaveCount(2);

    $sum = $transaction->journalEntries->sum('amount');
    expect($sum)->toBe(0);

    // Debit entry is positive, credit entry is negative
    $debitEntry = $transaction->journalEntries->firstWhere('account_id', $this->debitAccount->id);
    $creditEntry = $transaction->journalEntries->firstWhere('account_id', $this->creditAccount->id);

    expect($debitEntry->amount)->toBe(1000);
    expect($creditEntry->amount)->toBe(-1000);
});

test('recordTransaction rejects zero or negative amounts', function () {
    $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        0,
        'Should fail',
    );
})->throws(\InvalidArgumentException::class);

test('hash chain links transactions correctly', function () {
    $tx1 = $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        100,
        'First transaction',
    );

    $tx2 = $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        200,
        'Second transaction',
    );

    expect($tx1->previous_hash)->toBeNull();
    expect($tx2->previous_hash)->toBe($tx1->hash);
});

test('verifyChain returns healthy for a valid chain', function () {
    $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        100,
        'Transaction A',
    );

    $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        200,
        'Transaction B',
    );

    $result = $this->ledger->verifyChain();

    expect($result['status'])->toBe('healthy');
    expect($result['valid_count'])->toBe(2);
    expect($result['total_count'])->toBe(2);
    expect($result['broken_at'])->toBeNull();
});

test('verifyChain detects tampered hash', function () {
    $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        100,
        'Transaction A',
    );

    $tx2 = $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        200,
        'Transaction B',
    );

    // Tamper with the second transaction's hash
    Transaction::where('id', $tx2->id)->update(['hash' => 'tampered_hash_value']);

    $result = $this->ledger->verifyChain();

    expect($result['status'])->toBe('compromised');
    expect($result['broken_at'])->toBe($tx2->id);
});

test('verifyChain detects broken previous_hash link', function () {
    $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        100,
        'Transaction A',
    );

    $tx2 = $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        200,
        'Transaction B',
    );

    // Break the chain link
    Transaction::where('id', $tx2->id)->update(['previous_hash' => 'wrong_hash']);

    $result = $this->ledger->verifyChain();

    expect($result['status'])->toBe('compromised');
    expect($result['broken_at'])->toBe($tx2->id);
});

test('getBalance returns correct balance after multiple transactions', function () {
    $this->ledger->recordTransaction(
        $this->debitAccount->id,
        $this->creditAccount->id,
        500,
        'Fund wallet',
    );

    $this->ledger->recordTransaction(
        $this->creditAccount->id,
        $this->debitAccount->id,
        100,
        'Spend tokens',
    );

    // Wallet was debited +500, then credited -100 = 400
    expect($this->ledger->getBalance($this->debitAccount->id))->toBe(400);
    // Revenue was credited -500, then debited +100 = -400
    expect($this->ledger->getBalance($this->creditAccount->id))->toBe(-400);
});

test('verifyChain returns healthy for empty chain', function () {
    $result = $this->ledger->verifyChain();

    expect($result['status'])->toBe('healthy');
    expect($result['valid_count'])->toBe(0);
    expect($result['total_count'])->toBe(0);
});
