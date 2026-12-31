<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

use Tests\Support\Isolation\Fixtures\AddCatalogExamFixture;
use Tests\Support\Isolation\Fixtures\AgendaBlocksFixture;
use Tests\Support\Isolation\Fixtures\AgendaDaysFixture;
use Tests\Support\Isolation\Fixtures\AgendaWorkingHoursFixture;
use Tests\Support\Isolation\Fixtures\AmendmentFixture;
use Tests\Support\Isolation\Fixtures\AnamnesisFixture;
use Tests\Support\Isolation\Fixtures\AnamnesisVersionFixture;
use Tests\Support\Isolation\Fixtures\AnnulCertificateFixture;
use Tests\Support\Isolation\Fixtures\AnnulClinicalNoteFixture;
use Tests\Support\Isolation\Fixtures\AnnulExamRequestFixture;
use Tests\Support\Isolation\Fixtures\AnnulPrescriptionFixture;
use Tests\Support\Isolation\Fixtures\AppointmentFixture;
use Tests\Support\Isolation\Fixtures\AppointmentNoteFixture;
use Tests\Support\Isolation\Fixtures\AppointmentReminderFixture;
use Tests\Support\Isolation\Fixtures\AppointmentSeriesFixture;
use Tests\Support\Isolation\Fixtures\AppointmentStatusFixture;
use Tests\Support\Isolation\Fixtures\ApprovalFixture;
use Tests\Support\Isolation\Fixtures\CancellationFixture;
use Tests\Support\Isolation\Fixtures\CertificateFixture;
use Tests\Support\Isolation\Fixtures\CertificatePdfFixture;
use Tests\Support\Isolation\Fixtures\CertificatesFixture;
use Tests\Support\Isolation\Fixtures\ChangeCatalogExamFixture;
use Tests\Support\Isolation\Fixtures\ChangeUserKindFixture;
use Tests\Support\Isolation\Fixtures\ChangeUserPermissionsFixture;
use Tests\Support\Isolation\Fixtures\ClinicalNoteAddendumFixture;
use Tests\Support\Isolation\Fixtures\ClinicalNotesFixture;
use Tests\Support\Isolation\Fixtures\ClinicLogoContentFixture;
use Tests\Support\Isolation\Fixtures\CloseWaitlistRequestFixture;
use Tests\Support\Isolation\Fixtures\ClosureFixture;
use Tests\Support\Isolation\Fixtures\CorrectClinicalNoteFixture;
use Tests\Support\Isolation\Fixtures\CreatePlanFixture;
use Tests\Support\Isolation\Fixtures\DraftCertificateFixture;
use Tests\Support\Isolation\Fixtures\DraftPrescriptionFixture;
use Tests\Support\Isolation\Fixtures\EditWaitlistRequestFixture;
use Tests\Support\Isolation\Fixtures\ExamFileContentFixture;
use Tests\Support\Isolation\Fixtures\ExamFileFixture;
use Tests\Support\Isolation\Fixtures\ExamGroupFixture;
use Tests\Support\Isolation\Fixtures\ExamRequestFixture;
use Tests\Support\Isolation\Fixtures\ExamRequestsFixture;
use Tests\Support\Isolation\Fixtures\FiscalNoteContentFixture;
use Tests\Support\Isolation\Fixtures\FiscalNoteFixture;
use Tests\Support\Isolation\Fixtures\InvoiceFixture;
use Tests\Support\Isolation\Fixtures\IssueAnamnesisLinkFixture;
use Tests\Support\Isolation\Fixtures\IssueCertificateFixture;
use Tests\Support\Isolation\Fixtures\IssuePrescriptionFixture;
use Tests\Support\Isolation\Fixtures\NoteAppointmentsFixture;
use Tests\Support\Isolation\Fixtures\NoteTemplateCategoryFixture;
use Tests\Support\Isolation\Fixtures\PatientFixture;
use Tests\Support\Isolation\Fixtures\PatientPlansFixture;
use Tests\Support\Isolation\Fixtures\PatientReceivablesFixture;
use Tests\Support\Isolation\Fixtures\PaymentFixture;
use Tests\Support\Isolation\Fixtures\PendingInvitationFixture;
use Tests\Support\Isolation\Fixtures\PerformUnitFixture;
use Tests\Support\Isolation\Fixtures\PlanFixture;
use Tests\Support\Isolation\Fixtures\PlanInstallmentsFixture;
use Tests\Support\Isolation\Fixtures\PrescriptionFixture;
use Tests\Support\Isolation\Fixtures\PrescriptionPdfFixture;
use Tests\Support\Isolation\Fixtures\PrescriptionsFixture;
use Tests\Support\Isolation\Fixtures\PrescriptionTemplateFixture;
use Tests\Support\Isolation\Fixtures\PriceAdjustmentFixture;
use Tests\Support\Isolation\Fixtures\PriceTableFixture;
use Tests\Support\Isolation\Fixtures\ProcedureFixture;
use Tests\Support\Isolation\Fixtures\ProcedureGroupFixture;
use Tests\Support\Isolation\Fixtures\ProcedurePriceFixture;
use Tests\Support\Isolation\Fixtures\ProposalFixture;
use Tests\Support\Isolation\Fixtures\ReactivateUserFixture;
use Tests\Support\Isolation\Fixtures\ReceiptFixture;
use Tests\Support\Isolation\Fixtures\RecordAnamnesisFixture;
use Tests\Support\Isolation\Fixtures\RecordClinicalNoteFixture;
use Tests\Support\Isolation\Fixtures\RemoveAgendaBlockFixture;
use Tests\Support\Isolation\Fixtures\RemoveClinicHolidayFixture;
use Tests\Support\Isolation\Fixtures\RemovePatientFixture;
use Tests\Support\Isolation\Fixtures\RemoveUserFixture;
use Tests\Support\Isolation\Fixtures\RequestExamsFixture;
use Tests\Support\Isolation\Fixtures\RescheduleAppointmentFixture;
use Tests\Support\Isolation\Fixtures\RescheduleFixture;
use Tests\Support\Isolation\Fixtures\ReversalFixture;
use Tests\Support\Isolation\Fixtures\ReviewAnamnesisFixture;
use Tests\Support\Isolation\Fixtures\RevokeAnamnesisLinkFixture;
use Tests\Support\Isolation\Fixtures\SavedFilterFixture;
use Tests\Support\Isolation\Fixtures\ScheduleAppointmentFixture;
use Tests\Support\Isolation\Fixtures\SearchAgendaFixture;
use Tests\Support\Isolation\Fixtures\UndoUnitFixture;
use Tests\Support\Isolation\Fixtures\UpdatePatientFixture;
use Tests\Support\Isolation\Fixtures\UpdateUserProfileFixture;
use Tests\Support\Isolation\Fixtures\UploadExamFileFixture;
use Tests\Support\Isolation\Fixtures\UserPermissionsFixture;
use Tests\Support\Isolation\Fixtures\WaitlistMatchesFixture;

/**
 * The fixture of every API route with a resource parameter, keyed by
 * "METHOD uri" exactly as `php artisan route:list` shows it. The S-02 test fails
 * for a route missing here, so a module that adds such a route adds its fixture
 * in the same change (RN-IAM-001).
 */
final class CrossTenantFixtures
{
    /**
     * @return array<string, class-string<CrossTenantFixture>>
     */
    public static function all(): array
    {
        return [
            'PUT api/v1/saved-filters/{filter}' => SavedFilterFixture::class,
            'DELETE api/v1/saved-filters/{filter}' => SavedFilterFixture::class,
            'GET api/v1/users/{user}/permissions' => UserPermissionsFixture::class,
            'PUT api/v1/users/{user}/permissions' => ChangeUserPermissionsFixture::class,
            'PUT api/v1/users/{user}/kind' => ChangeUserKindFixture::class,
            'PUT api/v1/users/{user}/profile' => UpdateUserProfileFixture::class,
            'DELETE api/v1/users/{user}' => RemoveUserFixture::class,
            'POST api/v1/users/{user}/reactivation' => ReactivateUserFixture::class,
            'DELETE api/v1/users/invitations/{invitation}' => PendingInvitationFixture::class,
            'POST api/v1/users/invitations/{invitation}/resend' => PendingInvitationFixture::class,
            'GET api/v1/patients/{patient}' => PatientFixture::class,
            'PUT api/v1/patients/{patient}' => UpdatePatientFixture::class,
            'DELETE api/v1/patients/{patient}' => RemovePatientFixture::class,
            'GET api/v1/agendas/{professional}/days' => AgendaDaysFixture::class,
            'GET api/v1/agendas/{professional}/appointments' => SearchAgendaFixture::class,
            'PUT api/v1/waitlist/{waitlistRequest}' => EditWaitlistRequestFixture::class,
            'POST api/v1/waitlist/{waitlistRequest}/close' => CloseWaitlistRequestFixture::class,
            'GET api/v1/agendas/{professional}/waitlist-matches' => WaitlistMatchesFixture::class,
            'GET api/v1/agendas/{professional}/working-hours' => AgendaWorkingHoursFixture::class,
            'PUT api/v1/agendas/{professional}/working-hours' => AgendaWorkingHoursFixture::class,
            'POST api/v1/agendas/{professional}/appointments' => ScheduleAppointmentFixture::class,
            'POST api/v1/agendas/{professional}/appointment-series/preview' => AppointmentSeriesFixture::class,
            'POST api/v1/agendas/{professional}/appointment-series' => AppointmentSeriesFixture::class,
            'GET api/v1/agendas/{professional}/blocks' => AgendaBlocksFixture::class,
            'POST api/v1/agendas/{professional}/blocks' => AgendaBlocksFixture::class,
            'DELETE api/v1/agenda-blocks/{block}' => RemoveAgendaBlockFixture::class,
            'DELETE api/v1/clinic-holidays/{holiday}' => RemoveClinicHolidayFixture::class,
            'GET api/v1/appointments/{appointment}' => AppointmentFixture::class,
            'PUT api/v1/appointments/{appointment}/time' => RescheduleAppointmentFixture::class,
            'PUT api/v1/appointments/{appointment}/status' => AppointmentStatusFixture::class,
            'PUT api/v1/appointments/{appointment}/reminder' => AppointmentReminderFixture::class,
            'PUT api/v1/appointments/{appointment}/note' => AppointmentNoteFixture::class,
            'GET api/v1/patients/{patient}/clinical-notes' => ClinicalNotesFixture::class,
            'POST api/v1/patients/{patient}/clinical-notes' => RecordClinicalNoteFixture::class,
            'GET api/v1/patients/{patient}/clinical-notes/appointments' => NoteAppointmentsFixture::class,
            'PUT api/v1/clinical-notes/{note}' => CorrectClinicalNoteFixture::class,
            'POST api/v1/clinical-notes/{note}/annul' => AnnulClinicalNoteFixture::class,
            'POST api/v1/clinical-notes/{note}/addenda' => ClinicalNoteAddendumFixture::class,
            'PUT api/v1/note-templates/{category}' => NoteTemplateCategoryFixture::class,
            'DELETE api/v1/note-templates/{category}' => NoteTemplateCategoryFixture::class,
            'PUT api/v1/prescription-templates/{template}' => PrescriptionTemplateFixture::class,
            'DELETE api/v1/prescription-templates/{template}' => PrescriptionTemplateFixture::class,
            'PUT api/v1/exam-groups/{group}' => ExamGroupFixture::class,
            'DELETE api/v1/exam-groups/{group}' => ExamGroupFixture::class,
            'POST api/v1/exam-groups/{group}/exams' => AddCatalogExamFixture::class,
            'PUT api/v1/exam-groups/{group}/exams/{exam}' => ChangeCatalogExamFixture::class,
            'PUT api/v1/procedure-groups/{group}' => ProcedureGroupFixture::class,
            'DELETE api/v1/procedure-groups/{group}' => ProcedureGroupFixture::class,
            'PUT api/v1/procedures/{procedure}' => ProcedureFixture::class,
            'DELETE api/v1/procedures/{procedure}' => ProcedureFixture::class,
            'PUT api/v1/price-tables/{table}' => PriceTableFixture::class,
            'DELETE api/v1/price-tables/{table}' => PriceTableFixture::class,
            'PUT api/v1/price-tables/{table}/prices/{procedure}' => ProcedurePriceFixture::class,
            'POST api/v1/price-tables/{table}/adjustments/preview' => PriceAdjustmentFixture::class,
            'POST api/v1/price-tables/{table}/adjustments' => PriceAdjustmentFixture::class,
            'GET api/v1/patients/{patient}/exam-requests' => ExamRequestsFixture::class,
            'POST api/v1/patients/{patient}/exam-requests' => RequestExamsFixture::class,
            'GET api/v1/exam-requests/{request}' => ExamRequestFixture::class,
            'DELETE api/v1/exam-requests/{request}' => ExamRequestFixture::class,
            'POST api/v1/exam-requests/{request}/annul' => AnnulExamRequestFixture::class,
            'GET api/v1/exam-requests/{request}/pdf' => ExamRequestFixture::class,
            'POST api/v1/exam-requests/{request}/files' => UploadExamFileFixture::class,
            'GET api/v1/patients/{patient}/certificates' => CertificatesFixture::class,
            'POST api/v1/patients/{patient}/certificates' => DraftCertificateFixture::class,
            'GET api/v1/certificates/{certificate}' => CertificateFixture::class,
            'PUT api/v1/certificates/{certificate}' => CertificateFixture::class,
            'DELETE api/v1/certificates/{certificate}' => CertificateFixture::class,
            'POST api/v1/certificates/{certificate}/issue' => IssueCertificateFixture::class,
            'POST api/v1/certificates/{certificate}/annul' => AnnulCertificateFixture::class,
            'GET api/v1/certificates/{certificate}/pdf' => CertificatePdfFixture::class,
            'GET api/v1/patients/{patient}/prescriptions' => PrescriptionsFixture::class,
            'POST api/v1/patients/{patient}/prescriptions' => DraftPrescriptionFixture::class,
            'GET api/v1/prescriptions/{prescription}' => PrescriptionFixture::class,
            'PUT api/v1/prescriptions/{prescription}' => PrescriptionFixture::class,
            'DELETE api/v1/prescriptions/{prescription}' => PrescriptionFixture::class,
            'POST api/v1/prescriptions/{prescription}/issue' => IssuePrescriptionFixture::class,
            'POST api/v1/prescriptions/{prescription}/annul' => AnnulPrescriptionFixture::class,
            'GET api/v1/prescriptions/{prescription}/pdf' => PrescriptionPdfFixture::class,
            'GET api/v1/patients/{patient}/treatment-plans' => PatientPlansFixture::class,
            'POST api/v1/patients/{patient}/treatment-plans' => CreatePlanFixture::class,
            'GET api/v1/treatment-plans/{plan}' => PlanFixture::class,
            'PUT api/v1/treatment-plans/{plan}' => PlanFixture::class,
            'DELETE api/v1/treatment-plans/{plan}' => PlanFixture::class,
            'POST api/v1/treatment-plans/{plan}/refusal' => PlanFixture::class,
            'GET api/v1/treatment-plans/{plan}/installment-proposal' => ProposalFixture::class,
            'POST api/v1/treatment-plans/{plan}/approval' => ApprovalFixture::class,
            'POST api/v1/treatment-plans/{plan}/items/{item}/executions' => PerformUnitFixture::class,
            'DELETE api/v1/treatment-plans/{plan}/executions/{execution}' => UndoUnitFixture::class,
            'POST api/v1/treatment-plans/{plan}/closure' => ClosureFixture::class,
            'POST api/v1/treatment-plans/{plan}/cancellation' => CancellationFixture::class,
            'POST api/v1/treatment-plans/{plan}/amendment-preview' => AmendmentFixture::class,
            'POST api/v1/treatment-plans/{plan}/amendments' => AmendmentFixture::class,
            'GET api/v1/treatment-plans/{plan}/installments' => PlanInstallmentsFixture::class,
            'PATCH api/v1/treatment-plans/{plan}/installments/{installment}' => RescheduleFixture::class,
            'PUT api/v1/treatment-plans/{plan}/installments/{installment}/invoice' => InvoiceFixture::class,
            'POST api/v1/treatment-plans/{plan}/installments/{installment}/payments' => PaymentFixture::class,
            'POST api/v1/treatment-plans/{plan}/payments/{payment}/reversal' => ReversalFixture::class,
            'GET api/v1/patients/{patient}/receivables' => PatientReceivablesFixture::class,
            'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/link' => FiscalNoteFixture::class,
            'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/content' => FiscalNoteContentFixture::class,
            'GET api/v1/exam-files/{file}/link' => ExamFileFixture::class,
            'GET api/v1/exam-files/{file}/content' => ExamFileContentFixture::class,
            'GET api/v1/clinic/logo/{logo}/content' => ClinicLogoContentFixture::class,
            'DELETE api/v1/exam-files/{file}' => ExamFileFixture::class,
            'GET api/v1/patients/{patient}/anamnesis' => AnamnesisFixture::class,
            'POST api/v1/patients/{patient}/anamnesis' => RecordAnamnesisFixture::class,
            'GET api/v1/anamnesis/{anamnesis}' => AnamnesisVersionFixture::class,
            'POST api/v1/anamnesis/{anamnesis}/review' => ReviewAnamnesisFixture::class,
            'POST api/v1/patients/{patient}/anamnesis-links' => IssueAnamnesisLinkFixture::class,
            'POST api/v1/anamnesis-links/{link}/revoke' => RevokeAnamnesisLinkFixture::class,
            'GET api/v1/treatment-plans/{plan}/pdf' => PlanFixture::class,
            'GET api/v1/treatment-plans/{plan}/payments/{payment}/receipt' => ReceiptFixture::class,
        ];
    }
}
