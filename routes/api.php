<?php

use App\Http\Controllers\BillingController;
use App\Http\Controllers\MoyasarWebhookController;
use App\Http\Controllers\TaxFormController;
use App\Http\Controllers\ZatcaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'password.change', 'company'])->prefix('tax')->group(function (): void {
    Route::middleware('permission:view_reports')->group(function (): void {
        Route::get('/forms', [TaxFormController::class, 'definitions'])->name('api.tax.forms.index');
        Route::get('/runs/{taxReturnRunId}', [TaxFormController::class, 'showRun'])->name('api.tax.runs.show');
        Route::get('/runs/{taxReturnRunId}/export-preview', [TaxFormController::class, 'exportPreview'])->name('api.tax.runs.export-preview');
        Route::get('/runs/{taxReturnRunId}/export', [TaxFormController::class, 'export'])->name('api.tax.runs.export');
    });

    Route::middleware('permission:manage_accounts')->group(function (): void {
        Route::post('/forms/{taxFormDefinitionId}/runs', [TaxFormController::class, 'createRun'])->name('api.tax.runs.store');
        Route::patch('/runs/{taxReturnRunId}/fields/{taxFormFieldId}', [TaxFormController::class, 'updateField'])->name('api.tax.fields.update');
        Route::post('/runs/{taxReturnRunId}/recalculate', [TaxFormController::class, 'recalculate'])->name('api.tax.runs.recalculate');
        Route::post('/runs/{taxReturnRunId}/approve', [TaxFormController::class, 'approve'])->name('api.tax.runs.approve');
    });
});

Route::middleware(['web', 'auth', 'password.change', 'company', 'plan.feature:zatca_phase2'])->prefix('zatca')->group(function (): void {
    Route::get('/device', [ZatcaController::class, 'showDevice'])
        ->name('api.zatca.device.show')
        ->middleware('permission:view_reports');

    Route::middleware('permission:manage_settings')->group(function (): void {
        Route::put('/device', [ZatcaController::class, 'configureDevice'])->name('api.zatca.device.configure');
        Route::post('/device/compliance-csid', [ZatcaController::class, 'onboardCompliance'])->name('api.zatca.device.compliance');
        Route::post('/device/production-csid', [ZatcaController::class, 'promoteProduction'])->name('api.zatca.device.production');
    });

    Route::middleware('permission:manage_invoices')->group(function (): void {
        Route::get('/invoices/{invoiceId}', [ZatcaController::class, 'showInvoice'])->name('api.zatca.invoices.show');
        Route::post('/invoices/{invoiceId}/generate', [ZatcaController::class, 'generateInvoice'])->name('api.zatca.invoices.generate');
        Route::post('/invoices/{invoiceId}/sign', [ZatcaController::class, 'signInvoice'])->name('api.zatca.invoices.sign');
        Route::get('/invoices/{invoiceId}/verify', [ZatcaController::class, 'verifyInvoice'])->name('api.zatca.invoices.verify');
        Route::get('/invoices/{invoiceId}/xml', [ZatcaController::class, 'downloadXml'])->name('api.zatca.invoices.xml');
        Route::post('/invoices/{invoiceId}/submit', [ZatcaController::class, 'submitInvoice'])->name('api.zatca.invoices.submit');
    });
});

Route::middleware(['web', 'auth', 'password.change', 'company'])->prefix('billing')->group(function (): void {
    Route::get('/plans', [BillingController::class, 'apiPlans'])->name('api.billing.plans');
    Route::get('/subscription', [BillingController::class, 'apiCurrent'])->name('api.billing.subscription');

    Route::middleware('permission:manage_settings')->group(function (): void {
        Route::post('/subscribe', [BillingController::class, 'apiSubscribe'])->name('api.billing.subscribe');
        Route::post('/cancel', [BillingController::class, 'apiCancel'])->name('api.billing.cancel');
    });
});

// Stateless payment gateway webhooks (authenticated via signed/shared secret header)
Route::post('/webhooks/moyasar', [MoyasarWebhookController::class, 'webhook'])->name('api.webhooks.moyasar');
