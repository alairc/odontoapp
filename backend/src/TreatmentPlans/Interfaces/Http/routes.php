<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\AmendmentPreviewController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\AmendPlanController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\ApprovePlanController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\CancelPlanController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\ChangePlanController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\CloseTreatmentController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\CreatePlanController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\DiscardPlanController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\InstallmentProposalController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\PatientPlansController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\PerformUnitController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\PlanController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\QuotePdfController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\RefusePlanController;
use OdontoApp\TreatmentPlans\Interfaces\Http\Controllers\UndoUnitController;

/* Routes of the TreatmentPlans module (PRD-006 §2), under /api/v1. */

Route::middleware('auth')->group(function (): void {
    Route::get('patients/{patient}/treatment-plans', PatientPlansController::class);
    Route::post('patients/{patient}/treatment-plans', CreatePlanController::class);
    Route::get('treatment-plans/{plan}', PlanController::class);
    Route::put('treatment-plans/{plan}', ChangePlanController::class);
    Route::delete('treatment-plans/{plan}', DiscardPlanController::class);
    Route::post('treatment-plans/{plan}/refusal', RefusePlanController::class);
    Route::get('treatment-plans/{plan}/installment-proposal', InstallmentProposalController::class);
    Route::post('treatment-plans/{plan}/approval', ApprovePlanController::class);
    Route::post('treatment-plans/{plan}/items/{item}/executions', PerformUnitController::class);
    Route::delete('treatment-plans/{plan}/executions/{execution}', UndoUnitController::class);
    Route::post('treatment-plans/{plan}/closure', CloseTreatmentController::class);
    Route::post('treatment-plans/{plan}/cancellation', CancelPlanController::class);
    Route::post('treatment-plans/{plan}/amendment-preview', AmendmentPreviewController::class);
    Route::post('treatment-plans/{plan}/amendments', AmendPlanController::class);
    Route::get('treatment-plans/{plan}/pdf', QuotePdfController::class);
});
