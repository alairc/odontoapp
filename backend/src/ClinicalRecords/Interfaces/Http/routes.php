<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AddCatalogExamController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AddClinicalNoteAddendumController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnamnesisController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnamnesisQuestionnaireController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnamnesisVersionController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnnulCertificateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnnulClinicalNoteController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnnulExamRequestController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\AnnulPrescriptionController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CertificateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CertificatePdfController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CertificatesController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ChangeCatalogExamController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ChangeCertificateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ChangeNoteTemplateCategoryController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ChangePrescriptionController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ChangePrescriptionTemplateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ClinicalNotesController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CorrectClinicalNoteController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CreateExamGroupController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CreateNoteTemplateCategoryController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\CreatePrescriptionTemplateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\DraftCertificateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\DraftPrescriptionController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ExamCatalogController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ExamFileContentController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ExamFileLinkController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ExamRequestController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ExamRequestPdfController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ExamRequestsController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ExamStorageController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\InspectAnamnesisLinkController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\IssueAnamnesisLinkController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\IssueCertificateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\IssuePrescriptionController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\NoteAppointmentsController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\NoteTemplatesController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\PrescriptionController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\PrescriptionPdfController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\PrescriptionsController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\PrescriptionTemplatesController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RecordAnamnesisController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RecordClinicalNoteController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RemoveCertificateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RemoveExamFileController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RemoveExamGroupController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RemoveExamRequestController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RemoveNoteTemplateCategoryController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RemovePrescriptionController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RemovePrescriptionTemplateController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RenameExamGroupController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RequestExamsController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\ReviewAnamnesisController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\RevokeAnamnesisLinkController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\SubmitAnamnesisLinkController;
use OdontoApp\ClinicalRecords\Interfaces\Http\Controllers\UploadExamFileController;
use OdontoApp\Shared\Interfaces\Http\Middleware\ResolveTenant;

/*
 * Routes of ClinicalRecords, under /api/v1 and the "api" group (ADR-0002 §2),
 * loaded by ClinicalRecordsServiceProvider. The clinic is always the one of the
 * logged-in user, except on the page of an anamnesis link: it enters the
 * tenant of the link it resolves (ADR-0004 §5), without login, and is limited
 * per IP (RN-PRO-016, D-081).
 */

Route::withoutMiddleware([ResolveTenant::class])->middleware('throttle:anamnesis-link')->group(function (): void {
    Route::post('anamnesis-link/inspect', InspectAnamnesisLinkController::class);
    Route::post('anamnesis-link/submit', SubmitAnamnesisLinkController::class);
});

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
    Route::get('prescription-templates', PrescriptionTemplatesController::class);
    Route::post('prescription-templates', CreatePrescriptionTemplateController::class);
    Route::put('prescription-templates/{template}', ChangePrescriptionTemplateController::class);
    Route::delete('prescription-templates/{template}', RemovePrescriptionTemplateController::class);
    Route::get('exam-groups', ExamCatalogController::class);
    Route::post('exam-groups', CreateExamGroupController::class);
    Route::put('exam-groups/{group}', RenameExamGroupController::class);
    Route::delete('exam-groups/{group}', RemoveExamGroupController::class);
    Route::post('exam-groups/{group}/exams', AddCatalogExamController::class);
    Route::put('exam-groups/{group}/exams/{exam}', ChangeCatalogExamController::class);
    Route::get('patients/{patient}/exam-requests', ExamRequestsController::class);
    Route::post('patients/{patient}/exam-requests', RequestExamsController::class);
    Route::get('exam-requests/{request}', ExamRequestController::class);
    Route::delete('exam-requests/{request}', RemoveExamRequestController::class);
    Route::post('exam-requests/{request}/annul', AnnulExamRequestController::class);
    Route::get('exam-requests/{request}/pdf', ExamRequestPdfController::class);
    Route::post('exam-requests/{request}/files', UploadExamFileController::class);
    Route::get('exam-files/{file}/link', ExamFileLinkController::class);
    Route::get('exam-files/{file}/content', ExamFileContentController::class);
    Route::delete('exam-files/{file}', RemoveExamFileController::class);
    Route::get('exam-storage', ExamStorageController::class);
    Route::get('patients/{patient}/certificates', CertificatesController::class);
    Route::post('patients/{patient}/certificates', DraftCertificateController::class);
    Route::get('certificates/{certificate}', CertificateController::class);
    Route::put('certificates/{certificate}', ChangeCertificateController::class);
    Route::delete('certificates/{certificate}', RemoveCertificateController::class);
    Route::post('certificates/{certificate}/issue', IssueCertificateController::class);
    Route::post('certificates/{certificate}/annul', AnnulCertificateController::class);
    Route::get('certificates/{certificate}/pdf', CertificatePdfController::class);
    Route::get('patients/{patient}/prescriptions', PrescriptionsController::class);
    Route::post('patients/{patient}/prescriptions', DraftPrescriptionController::class);
    Route::get('prescriptions/{prescription}', PrescriptionController::class);
    Route::put('prescriptions/{prescription}', ChangePrescriptionController::class);
    Route::delete('prescriptions/{prescription}', RemovePrescriptionController::class);
    Route::post('prescriptions/{prescription}/issue', IssuePrescriptionController::class);
    Route::post('prescriptions/{prescription}/annul', AnnulPrescriptionController::class);
    Route::get('prescriptions/{prescription}/pdf', PrescriptionPdfController::class);
    Route::get('patients/{patient}/anamnesis', AnamnesisController::class);
    Route::post('patients/{patient}/anamnesis', RecordAnamnesisController::class);
    Route::get('anamnesis/{anamnesis}', AnamnesisVersionController::class);
    Route::post('anamnesis/{anamnesis}/review', ReviewAnamnesisController::class);
    Route::get('anamnesis-questionnaire', AnamnesisQuestionnaireController::class);
    Route::post('patients/{patient}/anamnesis-links', IssueAnamnesisLinkController::class);
    Route::post('anamnesis-links/{link}/revoke', RevokeAnamnesisLinkController::class);
});
