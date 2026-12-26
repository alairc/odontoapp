<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Receivables\Interfaces\Http\Controllers\PlanInstallmentsController;

/* Routes of the Receivables module (PRD-006 §3), under /api/v1. */

Route::middleware('auth')->group(function (): void {
    Route::get('treatment-plans/{plan}/installments', PlanInstallmentsController::class);
});
