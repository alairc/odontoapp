<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrintPrescription;
use OdontoApp\ClinicalRecords\Interfaces\Http\PdfResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/prescriptions/{prescription}/pdf: the PDF of an issued prescription, with clinical.view (RN-PRO-046). */
final readonly class PrescriptionPdfController
{
    public function __construct(
        private PrintPrescription $printPrescription,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $prescription): Response
    {
        return PdfResponse::of($this->printPrescription->handle($this->actor->get(), new Uuid($prescription)));
    }
}
