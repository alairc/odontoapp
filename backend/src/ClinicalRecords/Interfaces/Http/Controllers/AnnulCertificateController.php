<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Certificates\AnnulCertificate;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\AnnulExamRequestRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/certificates/{certificate}/annul: annuls an issued certificate, with a reason (RN-PRO-046). */
final readonly class AnnulCertificateController
{
    public function __construct(
        private AnnulCertificate $annulCertificate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AnnulExamRequestRequest $input, string $certificate): JsonResponse
    {
        return new JsonResponse(['data' => $this->annulCertificate->handle($this->actor->get(), new Uuid($certificate), $input->version(), $input->reason())]);
    }
}
