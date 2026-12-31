<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use Tests\Support\Authorization\Fixtures\AddWaitlistRequestFixture;
use Tests\Support\Authorization\Fixtures\CreateClinicHolidayFixture;
use Tests\Support\Authorization\Fixtures\CreateExamGroupFixture;
use Tests\Support\Authorization\Fixtures\CreateNoteTemplateCategoryFixture;
use Tests\Support\Authorization\Fixtures\CreatePrescriptionTemplateFixture;
use Tests\Support\Authorization\Fixtures\CreatePriceTableFixture;
use Tests\Support\Authorization\Fixtures\CreateProcedureFixture;
use Tests\Support\Authorization\Fixtures\CreateProcedureGroupFixture;
use Tests\Support\Authorization\Fixtures\EmptyCallFixture;
use Tests\Support\Authorization\Fixtures\InviteUserFixture;
use Tests\Support\Authorization\Fixtures\PaymentsReportFixture;
use Tests\Support\Authorization\Fixtures\RegisterPatientFixture;
use Tests\Support\Authorization\Fixtures\ReportExportFixture;
use Tests\Support\Authorization\Fixtures\ReportPeriodFixture;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Isolation\Fixtures\AddCatalogExamFixture;
use Tests\Support\Isolation\Fixtures\AgendaBlocksFixture;
use Tests\Support\Isolation\Fixtures\AgendaWorkingHoursFixture;
use Tests\Support\Isolation\Fixtures\AmendmentFixture;
use Tests\Support\Isolation\Fixtures\AnamnesisFixture;
use Tests\Support\Isolation\Fixtures\AnamnesisVersionFixture;
use Tests\Support\Isolation\Fixtures\AnnulCertificateFixture;
use Tests\Support\Isolation\Fixtures\AnnulClinicalNoteFixture;
use Tests\Support\Isolation\Fixtures\AnnulExamRequestFixture;
use Tests\Support\Isolation\Fixtures\AnnulPrescriptionFixture;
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
use Tests\Support\Isolation\Fixtures\ClinicalNoteAddendumFixture;
use Tests\Support\Isolation\Fixtures\ClinicalNotesFixture;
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
use Tests\Support\Isolation\Fixtures\ScheduleAppointmentFixture;
use Tests\Support\Isolation\Fixtures\UndoUnitFixture;
use Tests\Support\Isolation\Fixtures\UpdatePatientFixture;
use Tests\Support\Isolation\Fixtures\UpdateUserProfileFixture;
use Tests\Support\Isolation\Fixtures\UploadExamFileFixture;
use Tests\Support\Isolation\Fixtures\UserPermissionsFixture;

/**
 * The fixture of every API route that requires a permission, keyed by
 * "METHOD uri". The S-08 test fails for a route missing here, so a module that
 * adds such a route adds its fixture in the same change (ADR-0015).
 */
final class PermissionRouteFixtures
{
    /**
     * @return array<string, class-string<CrossTenantFixture>>
     */
    public static function all(): array
    {
        return [
            'POST api/v1/users/invitations' => InviteUserFixture::class,
            'GET api/v1/users/{user}/permissions' => UserPermissionsFixture::class,
            'GET api/v1/users' => EmptyCallFixture::class,
            'GET api/v1/reports/overdue/export' => ReportExportFixture::class,
            'GET api/v1/reports/payments/export' => ReportExportFixture::class,
            'GET api/v1/reports/birthdays/export' => ReportExportFixture::class,
            'GET api/v1/reports/patients-to-return/export' => ReportExportFixture::class,
            'GET api/v1/reports/attended-patients/export' => ReportExportFixture::class,
            'GET api/v1/reports/birthdays' => ReportPeriodFixture::class,
            'GET api/v1/reports/patients-to-return' => EmptyCallFixture::class,
            'GET api/v1/reports/attended-patients' => ReportPeriodFixture::class,
            'DELETE api/v1/users/{user}' => RemoveUserFixture::class,
            'DELETE api/v1/users/invitations/{invitation}' => PendingInvitationFixture::class,
            'POST api/v1/users/invitations/{invitation}/resend' => PendingInvitationFixture::class,
            'PUT api/v1/users/{user}/profile' => UpdateUserProfileFixture::class,
            'POST api/v1/patients' => RegisterPatientFixture::class,
            'PUT api/v1/patients/{patient}' => UpdatePatientFixture::class,
            'DELETE api/v1/patients/{patient}' => RemovePatientFixture::class,
            'PUT api/v1/agendas/{professional}/working-hours' => AgendaWorkingHoursFixture::class,
            'POST api/v1/agendas/{professional}/appointments' => ScheduleAppointmentFixture::class,
            'POST api/v1/agendas/{professional}/appointment-series/preview' => AppointmentSeriesFixture::class,
            'POST api/v1/agendas/{professional}/appointment-series' => AppointmentSeriesFixture::class,
            'POST api/v1/agendas/{professional}/blocks' => AgendaBlocksFixture::class,
            'DELETE api/v1/agenda-blocks/{block}' => RemoveAgendaBlockFixture::class,
            'POST api/v1/clinic-holidays' => CreateClinicHolidayFixture::class,
            'DELETE api/v1/clinic-holidays/{holiday}' => RemoveClinicHolidayFixture::class,
            'PUT api/v1/appointments/{appointment}/time' => RescheduleAppointmentFixture::class,
            'PUT api/v1/appointments/{appointment}/status' => AppointmentStatusFixture::class,
            'PUT api/v1/appointments/{appointment}/reminder' => AppointmentReminderFixture::class,
            'PUT api/v1/appointments/{appointment}/note' => AppointmentNoteFixture::class,
            'POST api/v1/waitlist' => AddWaitlistRequestFixture::class,
            'PUT api/v1/waitlist/{waitlistRequest}' => EditWaitlistRequestFixture::class,
            'POST api/v1/waitlist/{waitlistRequest}/close' => CloseWaitlistRequestFixture::class,
            'GET api/v1/patients/{patient}/clinical-notes' => ClinicalNotesFixture::class,
            'POST api/v1/patients/{patient}/clinical-notes' => RecordClinicalNoteFixture::class,
            'GET api/v1/patients/{patient}/clinical-notes/appointments' => NoteAppointmentsFixture::class,
            'PUT api/v1/clinical-notes/{note}' => CorrectClinicalNoteFixture::class,
            'POST api/v1/clinical-notes/{note}/annul' => AnnulClinicalNoteFixture::class,
            'POST api/v1/clinical-notes/{note}/addenda' => ClinicalNoteAddendumFixture::class,
            'POST api/v1/note-templates' => CreateNoteTemplateCategoryFixture::class,
            'PUT api/v1/note-templates/{category}' => NoteTemplateCategoryFixture::class,
            'DELETE api/v1/note-templates/{category}' => NoteTemplateCategoryFixture::class,
            'POST api/v1/prescription-templates' => CreatePrescriptionTemplateFixture::class,
            'PUT api/v1/prescription-templates/{template}' => PrescriptionTemplateFixture::class,
            'DELETE api/v1/prescription-templates/{template}' => PrescriptionTemplateFixture::class,
            'POST api/v1/exam-groups' => CreateExamGroupFixture::class,
            'PUT api/v1/exam-groups/{group}' => ExamGroupFixture::class,
            'DELETE api/v1/exam-groups/{group}' => ExamGroupFixture::class,
            'POST api/v1/exam-groups/{group}/exams' => AddCatalogExamFixture::class,
            'PUT api/v1/exam-groups/{group}/exams/{exam}' => ChangeCatalogExamFixture::class,
            'POST api/v1/procedure-groups' => CreateProcedureGroupFixture::class,
            'PUT api/v1/procedure-groups/{group}' => ProcedureGroupFixture::class,
            'DELETE api/v1/procedure-groups/{group}' => ProcedureGroupFixture::class,
            'POST api/v1/procedures' => CreateProcedureFixture::class,
            'PUT api/v1/procedures/{procedure}' => ProcedureFixture::class,
            'DELETE api/v1/procedures/{procedure}' => ProcedureFixture::class,
            'POST api/v1/price-tables' => CreatePriceTableFixture::class,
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
            'GET api/v1/plan-accounts' => EmptyCallFixture::class,
            'GET api/v1/reports/overdue' => EmptyCallFixture::class,
            'GET api/v1/reports/payments' => PaymentsReportFixture::class,
            'GET api/v1/subscription/invoices' => EmptyCallFixture::class,
            'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/link' => FiscalNoteFixture::class,
            'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/content' => FiscalNoteContentFixture::class,
            'GET api/v1/exam-files/{file}/link' => ExamFileFixture::class,
            'GET api/v1/exam-files/{file}/content' => ExamFileContentFixture::class,
            'DELETE api/v1/exam-files/{file}' => ExamFileFixture::class,
            'GET api/v1/exam-storage' => EmptyCallFixture::class,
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
