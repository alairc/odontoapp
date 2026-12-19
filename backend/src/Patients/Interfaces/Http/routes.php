<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Patients\Interfaces\Http\Controllers\AutocompletePatientsController;
use OdontoApp\Patients\Interfaces\Http\Controllers\ListPatientsController;
use OdontoApp\Patients\Interfaces\Http\Controllers\PatientController;
use OdontoApp\Patients\Interfaces\Http\Controllers\RegisterPatientController;
use OdontoApp\Patients\Interfaces\Http\Controllers\RemovePatientController;
use OdontoApp\Patients\Interfaces\Http\Controllers\UpdatePatientController;

/*
 * Routes of Patients, under /api/v1 and the "api" group (ADR-0002 §2), loaded by
 * PatientsServiceProvider. The clinic is always the one of the logged-in user.
 */

Route::middleware('auth')->group(function (): void {
    Route::get('patients', ListPatientsController::class);
    Route::post('patients', RegisterPatientController::class);
    // Before patients/{patient}, which would take "autocomplete" as an id.
    Route::get('patients/autocomplete', AutocompletePatientsController::class);
    Route::get('patients/{patient}', PatientController::class);
    Route::put('patients/{patient}', UpdatePatientController::class);
    Route::delete('patients/{patient}', RemovePatientController::class);
});
