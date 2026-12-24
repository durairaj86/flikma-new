<?php

use App\Http\Controllers\Master\Settings\CompanyController;
use App\Http\Controllers\Master\Settings\InvoiceSettingsController;
use App\Http\Controllers\Master\Settings\MailSettingsController;
use App\Http\Controllers\Master\Settings\SettingsController;
use App\Http\Controllers\Zatca\ZatcaDeviceRegister;
use App\Http\Controllers\Zatca\ZatcaController;
use App\Http\Controllers\Zatca\ZatcaEGSController;

Route::prefix('settings')->group(function () {
    Route::get('/account', [\App\Http\Controllers\Master\UserController::class, 'profile']);
    Route::post('/account', [\App\Http\Controllers\Master\UserController::class, 'profileUpdate'])->name('user.profile.update');

    //Route::view('/company', 'modules.settings.company')->name('settings.company');
    Route::get('/invoice', [InvoiceSettingsController::class, 'edit'])->name('settings.invoice');
    Route::post('/invoice', [InvoiceSettingsController::class, 'store'])->name('settings.invoice.store');
    Route::post('/invoice/preview', [\App\Http\Controllers\Finance\Invoice\CustomerInvoiceController::class, 'previewTemplate'])->name('settings.invoice.preview');
    Route::view('/tax', 'modules.settings.tax')->name('settings.tax');
    Route::get('/crm', [\App\Http\Controllers\Master\Settings\CrmSettingsController::class, 'edit'])->name('settings.crm');
    Route::post('/crm', [\App\Http\Controllers\Master\Settings\CrmSettingsController::class, 'store'])->name('settings.crm.store');
    Route::get('/finance', [\App\Http\Controllers\Master\Settings\FinanceSettingsController::class, 'edit'])->name('settings.finance');
    Route::post('/finance', [\App\Http\Controllers\Master\Settings\FinanceSettingsController::class, 'store'])->name('settings.finance.store');
    Route::get('/quotation', [\App\Http\Controllers\Master\Settings\QuotationSettingsController::class, 'edit'])->name('settings.quotation');
    Route::post('/quotation', [\App\Http\Controllers\Master\Settings\QuotationSettingsController::class, 'store'])->name('settings.quotation.store');

    // Auto Mail Detect: choose a provider, then configure its mailbox and what may be read from it
    Route::get('/mail', [MailSettingsController::class, 'edit'])->name('settings.mail');
    Route::get('/mail/{provider}', [MailSettingsController::class, 'provider'])->name('settings.mail.provider');
    Route::post('/mail', [MailSettingsController::class, 'store'])->name('settings.mail.store');
    Route::post('/mail/test', [MailSettingsController::class, 'test'])->name('settings.mail.test');
    Route::post('/mail/run', [MailSettingsController::class, 'run'])->name('settings.mail.run');

    // Email Sending: the company's business emails through its own SMTP server (software emails always use .env)
    Route::get('/email', [\App\Http\Controllers\Master\Settings\EmailSendingSettingsController::class, 'edit'])->name('settings.email');
    Route::post('/email', [\App\Http\Controllers\Master\Settings\EmailSendingSettingsController::class, 'store'])->name('settings.email.store');
    Route::post('/email/test', [\App\Http\Controllers\Master\Settings\EmailSendingSettingsController::class, 'test'])->name('settings.email.test');


    Route::post('/company', [CompanyController::class, 'store'])->name('settings.company.store');
    Route::get('/company', [CompanyController::class, 'edit'])->name('settings.company.edit');

    Route::prefix('zatca')->group(function () {
        Route::get('/register', [ZatcaDeviceRegister::class, 'zatcaRegister']);
        Route::post('/register', [ZatcaDeviceRegister::class, 'detailSave']);
        Route::post('/register/save', [ZatcaDeviceRegister::class, 'zatcasave']);
        Route::post('/test/{type}/zatca', [ZatcaController::class, 'submitTestTax']);
        Route::post('/{mode}/register/zatca', [ZatcaEGSController::class, 'zatcaDeviceRegister']);
        Route::post('/onboard/csr', [\App\Http\Controllers\Zatca\ZatcaOnboardingController::class, 'csr']);
        Route::post('/onboard/compliance', [\App\Http\Controllers\Zatca\ZatcaOnboardingController::class, 'compliance']);
        Route::post('/onboard/checks', [\App\Http\Controllers\Zatca\ZatcaOnboardingController::class, 'checks']);
        Route::post('/onboard/production', [\App\Http\Controllers\Zatca\ZatcaOnboardingController::class, 'production']);
    });
});
