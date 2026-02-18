<?php

use App\Http\Controllers\Api\LedgerApiController;
use App\Http\Middleware\VerifyHmacSignature;
use Illuminate\Support\Facades\Route;

Route::middleware(VerifyHmacSignature::class)->prefix('ledger')->group(function () {
    Route::post('/transaction', [LedgerApiController::class, 'store'])->name('api.ledger.transaction');
    Route::get('/balance/{account}', [LedgerApiController::class, 'balance'])->name('api.ledger.balance');
    Route::get('/integrity', [LedgerApiController::class, 'integrity'])->name('api.ledger.integrity');
});
