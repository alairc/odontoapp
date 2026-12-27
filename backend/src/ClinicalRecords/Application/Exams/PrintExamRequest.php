<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Application\Documents\DocumentPrinter;
use OdontoApp\ClinicalRecords\Application\Documents\ExamRequestSheet;
use OdontoApp\ClinicalRecords\Application\Documents\Port\DocumentSheets;
use OdontoApp\ClinicalRecords\Application\Documents\PrintedDocument;
use OdontoApp\ClinicalRecords\Application\Documents\Signature;
use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateText;
use OdontoApp\ClinicalRecords\Domain\Exams\RequestedExam;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The PDF of an exam request, with clinical.view (RN-PRO-022). It has no
 * "issue": it prints with the data as they are now (RN-PRO-049): the
 * patient's name, the requester's CRO/UF and the clinic's header. The date
 * of the document is the day of the request. An annulled request does not
 * print. Printing is audited, without the content (RN-GER-009).
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class PrintExamRequest
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamRequestsDesk $desk,
        private ClinicProfessionals $professionals,
        private ClinicPatients $patients,
        private DocumentPrinter $printer,
        private DocumentSheets $sheets,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, EXAM_REQUEST_NOT_FOUND, EXAM_REQUEST_ANNULLED, PROFESSIONAL_LICENSE_REQUIRED,
     *                         FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function handle(Actor $actor, Uuid $requestId): PrintedDocument
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $request = $this->desk->get($requestId);
        $request->assertPrintable();

        $license = $this->professionals->licenseOf($request->requesterId())
            ?? throw DomainException::businessRule('PROFESSIONAL_LICENSE_REQUIRED', 'Cadastre o CRO/UF do profissional solicitante para imprimir a solicitação.');
        $patientName = $this->patients->activeNames([$request->patientId()])[$request->patientId()->value]
            ?? throw DomainException::notFound('EXAM_REQUEST_NOT_FOUND', 'Solicitação de exames não encontrada.');
        $header = $this->printer->header();
        $date = $request->requestedOn()->value;

        $sheet = new ExamRequestSheet(
            $this->printer->letterhead($header->tradeName, $header->address->line(), $header->commercialPhone),
            $patientName,
            CertificateText::date($date),
            array_map(static fn (RequestedExam $exam): string => $exam->name->value, $request->exams()),
            $request->note()?->value,
            Signature::of($license->name, $license->croNumber, $license->croState),
            DocumentPrinter::placeAndDate($header->address->city, $date),
        );
        $document = $this->printer->render($this->sheets->examRequest($sheet, $header->paperSize), $header->paperSize, "solicitacao-de-exames-{$date}.pdf");

        $this->audit->record(new AuditEntry('clinical.exam_request_printed', 'clinical.exam_request', $request->id(), $actor->userId, [
            'patient_id' => $request->patientId()->value,
        ]));

        return $document;
    }
}
