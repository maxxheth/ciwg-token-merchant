<?php

use App\Http\Controllers\LedgerController;
use App\Http\Controllers\SubscriptionController;
use App\Models\Transaction;
use App\Services\LedgerService;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () {
    return Inertia::render('welcome', [
        'canRegister' => Features::enabled(Features::registration()),
    ]);
})->name('home');

Route::get('dashboard', function () {
    /** @var \App\Models\User $user */
    $user = auth()->user();

    $wallet = $user->walletAccount;
    $subscription = $user->activeSubscription();
    $ledger = app(LedgerService::class);

    // Get recent transactions involving the user's wallet
    $transactions = [];
    if ($wallet) {
        $transactions = Transaction::query()
            ->whereHas('journalEntries', function ($query) use ($wallet) {
                $query->where('account_id', $wallet->id);
            })
            ->with(['journalEntries' => function ($query) use ($wallet) {
                $query->where('account_id', $wallet->id);
            }])
            ->orderByDesc('posted_at')
            ->limit(50)
            ->get()
            ->map(function (Transaction $transaction) {
                $walletEntry = $transaction->journalEntries->first();

                return [
                    'id' => $transaction->id,
                    'description' => $transaction->description,
                    'amount' => $walletEntry?->amount ?? 0,
                    'hash' => $transaction->hash,
                    'posted_at' => $transaction->posted_at->toIso8601String(),
                ];
            });
    }

    return Inertia::render('dashboard', [
        'walletBalance' => $wallet ? $ledger->getBalance($wallet->id) : 0,
        'walletAccountId' => $wallet?->id,
        'subscription' => $subscription ? [
            'id' => $subscription->id,
            'type' => $subscription->type->value,
            'typeLabel' => $subscription->type->label(),
            'status' => $subscription->status->value,
            'statusLabel' => $subscription->status->label(),
            'started_at' => $subscription->started_at->toIso8601String(),
            'ends_at' => $subscription->ends_at->toIso8601String(),
        ] : null,
        'transactions' => $transactions,
        'chainStatus' => $ledger->verifyChain(),
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/ledger', [LedgerController::class, 'store'])->name('ledger.store');
    Route::post('/subscriptions', [SubscriptionController::class, 'store'])->name('subscriptions.store');
    Route::delete('/subscriptions/{subscription}', [SubscriptionController::class, 'destroy'])->name('subscriptions.destroy');
});

require __DIR__.'/settings.php';
