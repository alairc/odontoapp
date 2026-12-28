<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Reporting\Interfaces\Http\Controllers\AttendedPatientsReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\BirthdaysReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\DashboardController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\OverdueReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\PatientsToReturnReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\PaymentsReportController;

/* Routes of the Reporting module (PRD-007), under /api/v1. */

Route::middleware('auth')->group(function (): void {
    Route::get('dashboard', DashboardController::class);
    Route::get('reports/overdue', OverdueReportController::class);
    Route::get('reports/payments', PaymentsReportController::class);
    Route::get('reports/birthdays', BirthdaysReportController::class);
    Route::get('reports/patients-to-return', PatientsToReturnReportController::class);
    Route::get('reports/attended-patients', AttendedPatientsReportController::class);
});
