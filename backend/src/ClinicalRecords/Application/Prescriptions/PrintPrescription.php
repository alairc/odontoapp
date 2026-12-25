<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use LogicException;
use OdontoApp\ClinicalRecords\Application\Documents\DocumentPrinter;
use OdontoApp\ClinicalRecords\Application\Documents\Port\DocumentSheets;
use OdontoApp\ClinicalRecords\Application\Documents\PrescriptionSheet;
use OdontoApp\ClinicalRecords\Application\Documents\PrintedDocument;
use OdontoApp\ClinicalRecords\Application\Documents\PrintedItem;
use OdontoApp\ClinicalRecords\Application\Documents\Signature;
use OdontoApp\ClinicalRecords\Contracts\Permissions;
use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateText;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The PDF of an issued prescription, with clinical.view (RN-PRO-046). It
 * prints what the prescription kept when it was issued (RN-PRO-049), with
 * the items of internal and of external use in sections of their own
 * (RN-PRO-042, CA-PRO-004). The logo and the A5/A4 paper are the clinic's
 * current ones (RN-PRO-045). Printing is audited, without the content.
 */
#[RequiresPermission(Permissions::CLINICAL_VIEW)]
final readonly class PrintPrescription
{
    public function __construct(
        private Authorizer $authorizer,
        private PrescriptionsDesk $desk,
        private DocumentPrinter $printer,
        private DocumentSheets $sheets,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PRESCRIPTION_NOT_FOUND, PRESCRIPTION_ANNULLED, PRESCRIPTION_NOT_ISSUED,
     *                         FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function handle(Actor $actor, Uuid $prescriptionId): PrintedDocument
    {
        $this->authorizer->check($actor, new Permission(Permissions::CLINICAL_VIEW));

        $prescription = $this->desk->get($prescriptionId);
        $prescription->assertPrintable();
        $issued = $prescription->issued() ?? throw new LogicException('An issued prescription keeps its printed data.');

        $sheet = new PrescriptionSheet(
            $this->printer->letterhead($issued->clinicName, $issued->clinicAddress, $issued->clinicPhone),
            $issued->patientName,
            CertificateText::date($issued->documentDate),
            array_map(PrintedItem::of(...), $prescription->itemsOf(PrescriptionUse::Internal)),
            array_map(PrintedItem::of(...), $prescription->itemsOf(PrescriptionUse::External)),
            $prescription->guidance()?->value,
            Signature::of($issued->professionalName, $issued->licenseNumber, $issued->licenseState),
            DocumentPrinter::placeAndDate($issued->clinicCity, $issued->documentDate),
        );
        $paper = $this->printer->header()->paperSize;
        $document = $this->printer->render($this->sheets->prescription($sheet, $paper), $paper, "receita-{$issued->documentDate}.pdf");

        $this->audit->record(new AuditEntry('clinical.prescription_printed', 'clinical.prescription', $prescription->id(), $actor->userId, [
            'patient_id' => $prescription->patientId()->value,
        ]));

        return $document;
    }
}
