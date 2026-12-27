<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

use OdontoApp\ClinicalRecords\Domain\Certificates\CertificateText;
use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeader;
use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\Letterhead;
use OdontoApp\Shared\Application\Documents\PrintedDocument;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * What printing a clinical document shares: the clinic's header and logo as
 * they are now (RN-PRO-049 keeps only the texts), its paper (RN-PRO-045)
 * and the call to the renderer.
 */
final readonly class DocumentPrinter
{
    public function __construct(
        private ClinicDocumentHeaders $headers,
        private TenantContext $tenant,
        private DocumentRenderer $renderer,
    ) {}

    /**
     * @throws DomainException CLINIC_NOT_FOUND
     */
    public function header(): ClinicDocumentHeader
    {
        return $this->headers->header($this->tenant->clinicId());
    }

    /**
     * The letterhead with the given texts and the current logo.
     *
     * @throws DomainException FILE_STORAGE_UNAVAILABLE (503)
     */
    public function letterhead(string $clinicName, string $address, ?string $phone): Letterhead
    {
        return new Letterhead($clinicName, $address, $phone, $this->headers->logo($this->tenant->clinicId())?->dataUri());
    }

    /**
     * @throws DomainException DOCUMENT_RENDERER_UNAVAILABLE (503)
     */
    public function render(string $html, PaperSize $paper, string $fileName): PrintedDocument
    {
        return new PrintedDocument($this->renderer->render($html, $paper), $fileName);
    }

    /** "{cidade}, dd/mm/aaaa" (RN-PRO-044). */
    public static function placeAndDate(string $city, string $isoDate): string
    {
        return $city.', '.CertificateText::date($isoDate);
    }
}
