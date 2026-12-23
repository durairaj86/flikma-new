<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Finance\Adjustment\CreditNoteController;
use App\Http\Controllers\Finance\Adjustment\CustomerDebitNoteController;
use App\Http\Controllers\Finance\Adjustment\DebitNoteController;

Route::namespace('finance')->prefix('adjustment')->group(function () {
    Route::prefix('credit-note')->group(function () {
        Route::view('/', 'modules.finance.credit-note.list')->name('adjustments.credit-notes');
        Route::post('/data', [CreditNoteController::class, 'fetchAllRows'])->name('adjustments.credit-notes.data');
        // Approve selected (Draft tab): each through updateStatus, needs the Approve right (path ends in /approve)
        Route::post('/bulk/approve', [CreditNoteController::class, 'bulkApprove']);
        Route::get('/create', [CreditNoteController::class, 'modal']);
        Route::post('/create', [CreditNoteController::class, 'store']);
        Route::get('/{id}/create', [CreditNoteController::class, 'edit']);
        Route::post('/{id}/create', [CreditNoteController::class, 'store']);
        Route::get('/invoice/{invoice}/lines', [CreditNoteController::class, 'invoiceLines'])->whereNumber('invoice');
        Route::get('/{id}/actions', [CreditNoteController::class, 'actions']);
        Route::post('/{id}/status/{status}', [CreditNoteController::class, 'updateStatus']);
        Route::delete('/{id}', [CreditNoteController::class, 'delete'])->whereNumber('id');
        Route::get('/{id}/overview', [CreditNoteController::class, 'overview']);
        Route::get('/{id}/print', [CreditNoteController::class, 'print']);
    });

    // debit note to a customer against their invoice (extra charge, raises the receivable)
    Route::prefix('customer-debit-note')->group(function () {
        Route::view('/', 'modules.finance.customer-debit-note.list')->name('adjustments.customer-debit-notes');
        Route::post('/data', [CustomerDebitNoteController::class, 'fetchAllRows'])->name('adjustments.customer-debit-notes.data');
        Route::post('/bulk/approve', [CustomerDebitNoteController::class, 'bulkApprove']);
        Route::get('/create', [CustomerDebitNoteController::class, 'modal']);
        Route::post('/create', [CustomerDebitNoteController::class, 'store']);
        Route::get('/{id}/create', [CustomerDebitNoteController::class, 'edit'])->whereNumber('id');
        Route::post('/{id}/create', [CustomerDebitNoteController::class, 'store'])->whereNumber('id');
        Route::get('/{id}/actions', [CustomerDebitNoteController::class, 'actions'])->whereNumber('id');
        Route::post('/{id}/status/{status}', [CustomerDebitNoteController::class, 'updateStatus'])->whereNumber('id')->whereNumber('status');
        Route::delete('/{id}', [CustomerDebitNoteController::class, 'delete'])->whereNumber('id');
        Route::get('/{id}/overview', [CustomerDebitNoteController::class, 'overview'])->whereNumber('id');
        Route::get('/{id}/print', [CustomerDebitNoteController::class, 'print'])->whereNumber('id');
    });

    Route::prefix('debit-note')->group(function () {
        Route::view('/', 'modules.finance.debit-note.list')->name('adjustments.debit-notes');
        Route::post('/data', [DebitNoteController::class, 'fetchAllRows'])->name('adjustments.debit-notes.data');
        // Approve selected (Draft tab): each through updateStatus, needs the Approve right (path ends in /approve)
        Route::post('/bulk/approve', [DebitNoteController::class, 'bulkApprove']);
        Route::get('/create', [DebitNoteController::class, 'modal']);
        Route::post('/create', [DebitNoteController::class, 'store']);
        Route::get('/{id}/create', [DebitNoteController::class, 'edit']);
        Route::post('/{id}/create', [DebitNoteController::class, 'store']);
        Route::get('/{id}/actions', [DebitNoteController::class, 'actions']);
        Route::post('/{id}/status/{status}', [DebitNoteController::class, 'updateStatus']);
        Route::delete('/{id}', [DebitNoteController::class, 'delete'])->whereNumber('id');
        Route::get('/{id}/overview', [DebitNoteController::class, 'overview']);
        Route::get('/{id}/print', [DebitNoteController::class, 'print']);
    });
});
