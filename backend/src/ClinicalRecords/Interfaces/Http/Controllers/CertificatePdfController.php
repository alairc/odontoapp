<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Certificates\PrintCertificate;
use OdontoApp\ClinicalRecords\Interfaces\Http\PdfResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/certificates/{certificate}/pdf: the PDF of an issued certificate, with clinical.view (RN-PRO-046). */
final readonly class CertificatePdfController
{
    public function __construct(
        private PrintCertificate $printCertificate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $certificate): Response
    {
        return PdfResponse::of($this->printCertificate->handle($this->actor->get(), new Uuid($certificate)));
    }
}
