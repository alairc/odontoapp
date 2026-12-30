<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\PlanUsageController;

/*
 * Routes of Subscriptions, under /api/v1 and the "api" group (ADR-0002 §2),
 * loaded by SubscriptionsServiceProvider.
 */

Route::middleware('auth')->group(function (): void {
    Route::get('subscription/usage', PlanUsageController::class);
});
