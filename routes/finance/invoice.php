<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Finance\Invoice\ProformaInvoiceController;
use App\Http\Controllers\Finance\Invoice\SupplierInvoiceController;
use App\Http\Controllers\Finance\Invoice\CustomerInvoiceController;

Route::namespace('finance')->prefix('invoice')->group(function () {
    Route::prefix('proforma')->group(function () {
        Route::view('/', 'modules.finance.proforma-invoice.list')->name('invoices.proforma');
        Route::get('/list/{job_id}', [ProformaInvoiceController::class, 'listBasedOnJob'])->name('invoices.proforma-with-job');
        Route::post('/data/{job_id}', [ProformaInvoiceController::class, 'fetchAllRows'])->name('invoices.proforma.data');
        Route::get('/create', [ProformaInvoiceController::class, 'modal']);
        Route::post('/create', [ProformaInvoiceController::class, 'store']);
        Route::get('/{id}/create', [ProformaInvoiceController::class, 'edit']);
        Route::post('/{id}/create', [ProformaInvoiceController::class, 'store']);
        Route::get('/{id}/actions', [ProformaInvoiceController::class, 'actions']);
        Route::post('/{id}/status/{status}', [ProformaInvoiceController::class, 'updateStatus']);
        Route::get('/{id}/overview', [ProformaInvoiceController::class, 'overview']);
        Route::get('/{id}/overview-drawer', [ProformaInvoiceController::class, 'overviewDrawer']);
        Route::get('/{id}/print', [ProformaInvoiceController::class, 'print']);
        Route::delete('/{id}', [ProformaInvoiceController::class, 'delete'])->whereNumber('id');
    });
    Route::prefix('supplier')->group(function () {
        Route::view('/', 'modules.finance.supplier-invoice.list')->name('invoices.supplier');
        Route::get('/list/{job_id}', [SupplierInvoiceController::class, 'listBasedOnJob'])->name('invoices.supplier-with-job');
        Route::post('/data/{job_id}', [SupplierInvoiceController::class, 'fetchAllRows'])->name('invoices.supplier.data');
        // Approve selected (Draft tab): each through updateStatus, needs the Approve right (path ends in /approve)
        Route::post('/bulk/approve', [SupplierInvoiceController::class, 'bulkApprove']);
        Route::get('/create', [SupplierInvoiceController::class, 'modal']);
        Route::post('/create', [SupplierInvoiceController::class, 'store']);
        Route::get('/{id}/create', [SupplierInvoiceController::class, 'edit']);
        Route::post('/{id}/create', [SupplierInvoiceController::class, 'store']);
        Route::get('/{id}/actions', [SupplierInvoiceController::class, 'actions']);
        Route::post('/{id}/status/{status}', [SupplierInvoiceController::class, 'updateStatus']);
        Route::delete('/{id}', [SupplierInvoiceController::class, 'delete'])->whereNumber('id');
        Route::get('/{id}/overview', [SupplierInvoiceController::class, 'overview']);
        Route::get('/{id}/overview-drawer', [SupplierInvoiceController::class, 'overviewDrawer']);
        Route::get('/{id}/print', [SupplierInvoiceController::class, 'print']);
        Route::post('/ai/scan-bill', [App\Http\Controllers\Finance\AiAssistController::class, 'scanSupplierBill'])->name('invoices.supplier.ai.scan-bill');
        Route::post('/ai/save-description', [App\Http\Controllers\Finance\AiAssistController::class, 'saveScannedDescription'])->name('invoices.supplier.ai.save-description');
        Route::post('/ai/save-supplier', [App\Http\Controllers\Finance\AiAssistController::class, 'saveScannedSupplier'])->name('invoices.supplier.ai.save-supplier');
    });
    // Provisional cost: the expected supplier cost of a job before the supplier's invoice arrives (replaced by itself when it is approved)
    Route::prefix('provisional-cost')->group(function () {
        Route::get('/', [\App\Http\Controllers\Finance\ProvisionalCostController::class, 'index'])->name('invoices.provisional-cost');
        Route::post('/data', [\App\Http\Controllers\Finance\ProvisionalCostController::class, 'data']);
        Route::get('/form/{id?}', [\App\Http\Controllers\Finance\ProvisionalCostController::class, 'form'])->whereNumber('id');
        Route::post('/save/{id?}', [\App\Http\Controllers\Finance\ProvisionalCostController::class, 'save'])->whereNumber('id');
        Route::post('/{id}/cancel', [\App\Http\Controllers\Finance\ProvisionalCostController::class, 'cancel'])->whereNumber('id');
        Route::get('/{id}/history', [\App\Http\Controllers\Finance\ProvisionalCostController::class, 'history'])->whereNumber('id');
    });
    Route::prefix('customer')->group(function () {
        Route::view('/', 'modules.finance.customer-invoice.list')->name('invoices.customer');
        Route::get('/list/{job_id}', [CustomerInvoiceController::class, 'listBasedOnJob'])->name('invoices.customer-with-job');
        Route::get('/job/{job}/costs', [CustomerInvoiceController::class, 'jobCosts'])->whereNumber('job')->name('invoices.customer.job-costs');
        Route::post('/data/{job_id}', [CustomerInvoiceController::class, 'fetchAllRows'])->name('invoices.customer.data');
        // Approve selected (Draft tab): each through updateStatus, needs the Approve right (path ends in /approve)
        Route::post('/bulk/approve', [CustomerInvoiceController::class, 'bulkApprove']);
        Route::get('/new', [CustomerInvoiceController::class, 'newPage'])->name('invoices.customer.new');
        Route::get('/gp-form', [CustomerInvoiceController::class, 'gpForm'])->name('invoices.customer.gp-form');
        Route::get('/create', [CustomerInvoiceController::class, 'modal']);
        Route::post('/create', [CustomerInvoiceController::class, 'store']);
        Route::get('/{id}/create', [CustomerInvoiceController::class, 'edit']);
        Route::post('/{id}/create', [CustomerInvoiceController::class, 'store']);
        Route::get('/{id}/actions', [CustomerInvoiceController::class, 'actions']);
        Route::post('/{id}/status/{status}', [CustomerInvoiceController::class, 'updateStatus']);
        Route::delete('/{id}', [CustomerInvoiceController::class, 'delete'])->whereNumber('id');
        Route::get('/{id}/overview', [CustomerInvoiceController::class, 'overview']);
        Route::get('/{id}/overview-drawer', [CustomerInvoiceController::class, 'overviewDrawer']);
        Route::get('/{id}/print', [CustomerInvoiceController::class, 'print']);
        Route::get('/{id}/payment-history', [CustomerInvoiceController::class, 'paymentHistory']);
    });
});
