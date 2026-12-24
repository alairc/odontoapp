<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AddClinicalNoteAddendumController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnamnesisController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnamnesisQuestionnaireController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnamnesisVersionController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnnulClinicalNoteController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ChangeNoteTemplateCategoryController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ClinicalNotesController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CorrectClinicalNoteController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CreateNoteTemplateCategoryController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\NoteAppointmentsController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\NoteTemplatesController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RecordAnamnesisController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RecordClinicalNoteController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RemoveNoteTemplateCategoryController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ReviewAnamnesisController;

/*
 * Routes of ClinicalRecords, under /api/v1 and the "api" group (ADR-0002 §2),
 * loaded by ClinicalRecordsServiceProvider. The clinic is always the one of the
 * logged-in user.
 */

Route::middleware('auth')->group(function (): void {
    Route::get('patients/{patient}/clinical-notes', ClinicalNotesController::class);
    Route::post('patients/{patient}/clinical-notes', RecordClinicalNoteController::class);
    Route::get('patients/{patient}/clinical-notes/appointments', NoteAppointmentsController::class);
    Route::put('clinical-notes/{note}', CorrectClinicalNoteController::class);
    Route::post('clinical-notes/{note}/annul', AnnulClinicalNoteController::class);
    Route::post('clinical-notes/{note}/addenda', AddClinicalNoteAddendumController::class);
    Route::get('note-templates', NoteTemplatesController::class);
    Route::post('note-templates', CreateNoteTemplateCategoryController::class);
    Route::put('note-templates/{category}', ChangeNoteTemplateCategoryController::class);
    Route::delete('note-templates/{category}', RemoveNoteTemplateCategoryController::class);
    Route::get('patients/{patient}/anamnesis', AnamnesisController::class);
    Route::post('patients/{patient}/anamnesis', RecordAnamnesisController::class);
    Route::get('anamnesis/{anamnesis}', AnamnesisVersionController::class);
    Route::post('anamnesis/{anamnesis}/review', ReviewAnamnesisController::class);
    Route::get('anamnesis-questionnaire', AnamnesisQuestionnaireController::class);
});
