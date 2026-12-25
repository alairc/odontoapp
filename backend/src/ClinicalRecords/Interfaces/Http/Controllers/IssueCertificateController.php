<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Certificates\IssueCertificate;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/certificates/{certificate}/issue: issues a certificate draft, by its Professional with a CRO/UF (RN-PRO-046). */
final readonly class IssueCertificateController
{
    public function __construct(
        private IssueCertificate $issueCertificate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $input, string $certificate): JsonResponse
    {
        return new JsonResponse(['data' => $this->issueCertificate->handle($this->actor->get(), new Uuid($certificate), $input->version())]);
    }
}
