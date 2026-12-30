<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Shared\Interfaces\Http\Middleware\ResolveTenant;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\ConfirmSignupController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\FiscalNoteContentController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\FiscalNoteLinkController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\InvoicesController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\PlanChangesController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\PlanUsageController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\RequestPlanChangeController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\RequestSignupController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\ResendSignupLinkController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\SitePlansController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\SubscriptionController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\SubscriptionStatusController;

/*
 * Routes of Subscriptions, under /api/v1 and the "api" group (ADR-0002 §2),
 * loaded by SubscriptionsServiceProvider.
 */

/*
 * The site (www), without login nor tenant: the proxy lets it reach only
 * /api/v1/public. Limited by IP (RN-ASS-023); the link, also by request.
 */
Route::withoutMiddleware([ResolveTenant::class])->prefix('public')->group(function (): void {
    Route::get('plans', SitePlansController::class)->middleware('throttle:site-read');
    Route::post('signups', RequestSignupController::class)->middleware('throttle:site-signup');
    Route::post('signups/confirmation', ConfirmSignupController::class)->middleware('throttle:site-link');
    Route::post('signups/confirmation-email', ResendSignupLinkController::class)->middleware('throttle:site-resend');
});

Route::middleware('auth')->group(function (): void {
    Route::get('subscription', SubscriptionController::class);
    Route::get('subscription/status', SubscriptionStatusController::class);
    Route::get('subscription/usage', PlanUsageController::class);
    Route::get('subscription/plan-changes', PlanChangesController::class);
    Route::post('subscription/plan-changes', RequestPlanChangeController::class);
    Route::get('subscription/invoices', InvoicesController::class);
    Route::get('subscription/invoices/{invoice}/fiscal-note/{kind}/link', FiscalNoteLinkController::class);
    Route::get('subscription/invoices/{invoice}/fiscal-note/{kind}/content', FiscalNoteContentController::class);
});
