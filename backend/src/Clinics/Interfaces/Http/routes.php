<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ChangeClinicLogoController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ChangeDocumentPaperSizeController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ClinicDataController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ClinicLogoContentController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\ClinicLogoLinkController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\RemoveClinicLogoController;
use OdontoApp\Clinics\Interfaces\Http\Controllers\UpdateClinicDataController;

/*
 * Routes of Clinics, under /api/v1 and the "api" group (ADR-0002 §2), loaded by
 * ClinicsServiceProvider. The clinic is always the one of the logged-in user.
 */

Route::middleware('auth')->group(function (): void {
    Route::get('clinic', ClinicDataController::class);
    Route::put('clinic', UpdateClinicDataController::class);
    Route::post('clinic/logo', ChangeClinicLogoController::class);
    Route::delete('clinic/logo', RemoveClinicLogoController::class);
    Route::get('clinic/logo/link', ClinicLogoLinkController::class);
    Route::get('clinic/logo/{logo}/content', ClinicLogoContentController::class);
    Route::put('clinic/document-settings', ChangeDocumentPaperSizeController::class);
});
