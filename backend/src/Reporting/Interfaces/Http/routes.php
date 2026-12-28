<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Reporting\Interfaces\Http\Controllers\DashboardController;

/* Routes of the Reporting module (PRD-007), under /api/v1. */

Route::middleware('auth')->group(function (): void {
    Route::get('dashboard', DashboardController::class);
});
