<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\FiscalNoteContentController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\FiscalNoteLinkController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\InvoicesController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\PlanChangesController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\PlanUsageController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\RequestPlanChangeController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\SubscriptionStatusController;

/*
 * Routes of Subscriptions, under /api/v1 and the "api" group (ADR-0002 §2),
 * loaded by SubscriptionsServiceProvider.
 */

Route::middleware('auth')->group(function (): void {
    Route::get('subscription/status', SubscriptionStatusController::class);
    Route::get('subscription/usage', PlanUsageController::class);
    Route::get('subscription/plan-changes', PlanChangesController::class);
    Route::post('subscription/plan-changes', RequestPlanChangeController::class);
    Route::get('subscription/invoices', InvoicesController::class);
    Route::get('subscription/invoices/{invoice}/fiscal-note/{kind}/link', FiscalNoteLinkController::class);
    Route::get('subscription/invoices/{invoice}/fiscal-note/{kind}/content', FiscalNoteContentController::class);
});
