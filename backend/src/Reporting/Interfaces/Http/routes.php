<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Reporting\Interfaces\Http\Controllers\AttendedPatientsReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\BirthdaysReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\ChangeSavedFilterController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\DashboardController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\ExportAttendedPatientsController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\ExportBirthdaysController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\ExportOverdueReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\ExportPatientsToReturnController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\ExportPaymentsReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\OverdueReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\PatientsToReturnReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\PaymentsReportController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\RecentReportsController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\RemoveSavedFilterController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\SavedFiltersController;
use OdontoApp\Reporting\Interfaces\Http\Controllers\SaveFilterController;

/* Routes of the Reporting module (PRD-007), under /api/v1. */

Route::middleware('auth')->group(function (): void {
    Route::get('dashboard', DashboardController::class);
    Route::get('reports/overdue', OverdueReportController::class);
    Route::get('reports/payments', PaymentsReportController::class);
    Route::get('reports/birthdays', BirthdaysReportController::class);
    Route::get('reports/patients-to-return', PatientsToReturnReportController::class);
    Route::get('reports/attended-patients', AttendedPatientsReportController::class);
    Route::get('reports/overdue/export', ExportOverdueReportController::class);
    Route::get('reports/payments/export', ExportPaymentsReportController::class);
    Route::get('reports/birthdays/export', ExportBirthdaysController::class);
    Route::get('reports/patients-to-return/export', ExportPatientsToReturnController::class);
    Route::get('reports/attended-patients/export', ExportAttendedPatientsController::class);
    Route::get('recent-reports', RecentReportsController::class);
    Route::get('saved-filters', SavedFiltersController::class);
    Route::post('saved-filters', SaveFilterController::class);
    Route::put('saved-filters/{filter}', ChangeSavedFilterController::class);
    Route::delete('saved-filters/{filter}', RemoveSavedFilterController::class);
});
