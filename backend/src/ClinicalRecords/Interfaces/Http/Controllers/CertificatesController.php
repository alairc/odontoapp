<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Certificates\ListCertificates;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/patients/{patient}/certificates: the certificates of a patient, with clinical.view (RN-PRO-046). */
final readonly class CertificatesController
{
    public function __construct(
        private ListCertificates $listCertificates,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->listCertificates->handle($this->actor->get(), new Uuid($patient))]);
    }
}
