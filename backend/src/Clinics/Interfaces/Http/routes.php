<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ClinicDataController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\UpdateClinicDataController;

/*
 * Routes of Clinics, under /api/v1 and the "api" group (ADR-0002 §2), loaded by
 * ClinicsServiceProvider. The clinic is always the one of the logged-in user.
 */

Route::middleware('auth')->group(function (): void {
    Route::get('clinic', ClinicDataController::class);
    Route::put('clinic', UpdateClinicDataController::class);
});
