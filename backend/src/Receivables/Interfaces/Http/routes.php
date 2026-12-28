<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Receivables\Interfaces\Http\Controllers\InvoiceController;
use OdontoApp\Receivables\Interfaces\Http\Controllers\ListAccountsController;
use OdontoApp\Receivables\Interfaces\Http\Controllers\PatientReceivablesController;
use OdontoApp\Receivables\Interfaces\Http\Controllers\PlanInstallmentsController;
use OdontoApp\Receivables\Interfaces\Http\Controllers\ReceiptPdfController;
use OdontoApp\Receivables\Interfaces\Http\Controllers\RecordPaymentController;
use OdontoApp\Receivables\Interfaces\Http\Controllers\RescheduleInstallmentController;
use OdontoApp\Receivables\Interfaces\Http\Controllers\ReversePaymentController;

/* Routes of the Receivables module (PRD-006 §3), under /api/v1. */

Route::middleware('auth')->group(function (): void {
    Route::get('treatment-plans/{plan}/installments', PlanInstallmentsController::class);
    Route::patch('treatment-plans/{plan}/installments/{installment}', RescheduleInstallmentController::class);
    Route::put('treatment-plans/{plan}/installments/{installment}/invoice', InvoiceController::class);
    Route::post('treatment-plans/{plan}/installments/{installment}/payments', RecordPaymentController::class);
    Route::post('treatment-plans/{plan}/payments/{payment}/reversal', ReversePaymentController::class);
    Route::get('treatment-plans/{plan}/payments/{payment}/receipt', ReceiptPdfController::class);
    Route::get('patients/{patient}/receivables', PatientReceivablesController::class);
    Route::get('plan-accounts', ListAccountsController::class);
});
