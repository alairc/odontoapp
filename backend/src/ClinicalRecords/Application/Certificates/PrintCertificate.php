<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Certificates;

use LogicException;
use OdontoApp\ClinicalRecords\Application\Documents\CertificateSheet;
use OdontoApp\ClinicalRecords\Application\Documents\DocumentPrinter;
use OdontoApp\ClinicalRecords\Application\Documents\Port\DocumentSheets;
use OdontoApp\ClinicalRecords\Application\Documents\PrintedDocument;
use OdontoApp\ClinicalRecords\Application\Documents\Signature;
use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The PDF of an issued certificate, with clinical.view (RN-PRO-046). It
 * prints what the certificate kept when it was issued (RN-PRO-049): printing
 * again gives the same paper. The logo and the A5/A4 paper are the clinic's
 * current ones (RN-PRO-045). Printing is a reading: it is audited, without
 * the content (RN-GER-009).
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class PrintCertificate
{
    public function __construct(
        private Authorizer $authorizer,
        private CertificatesDesk $desk,
        private DocumentPrinter $printer,
        private DocumentSheets $sheets,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, CERTIFICATE_NOT_FOUND, CERTIFICATE_ANNULLED, CERTIFICATE_NOT_ISSUED,
     *                         FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function handle(Actor $actor, Uuid $certificateId): PrintedDocument
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $certificate = $this->desk->get($certificateId);
        $certificate->assertPrintable();
        $issued = $certificate->issued() ?? throw new LogicException('An issued certificate keeps its printed data.');

        $sheet = new CertificateSheet(
            $this->printer->letterhead($issued->clinicName, $issued->clinicAddress, $issued->clinicPhone),
            $certificate->text($issued->patientName),
            $certificate->terms()->cid !== null,
            Signature::of($issued->professionalName, $issued->licenseNumber, $issued->licenseState),
            DocumentPrinter::placeAndDate($issued->clinicCity, $issued->documentDate),
        );
        $paper = $this->printer->header()->paperSize;
        $document = $this->printer->render($this->sheets->certificate($sheet, $paper), $paper, "atestado-{$issued->documentDate}.pdf");

        $this->audit->record(new AuditEntry('clinical.certificate_printed', 'clinical.certificate', $certificate->id(), $actor->userId, [
            'patient_id' => $certificate->patientId()->value,
        ]));

        return $document;
    }
}
