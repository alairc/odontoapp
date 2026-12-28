<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Reporting\Interfaces\Http\Controllers\BirthdaysReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\DashboardController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\PatientsSeenReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\PatientsToReturnReportController;

/* Routes of the Reporting module (PRD-007), under /api/v1. */

Route::middleware('auth')->group(function (): void {
    Route::get('dashboard', DashboardController::class);
    Route::get('reports/birthdays', BirthdaysReportController::class);
    Route::get('reports/patients-to-return', PatientsToReturnReportController::class);
    Route::get('reports/patients-seen', PatientsSeenReportController::class);
});
