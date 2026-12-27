<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Certificates\ShowCertificate;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/certificates/{certificate}: one certificate, with clinical.view (RN-PRO-046). */
final readonly class CertificateController
{
    public function __construct(
        private ShowCertificate $showCertificate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $certificate): JsonResponse
    {
        return new JsonResponse(['data' => $this->showCertificate->handle($this->actor->get(), new Uuid($certificate))]);
    }
}
