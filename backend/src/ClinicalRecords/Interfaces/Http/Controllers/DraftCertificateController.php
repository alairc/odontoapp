<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Certificates\DraftCertificate;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\CertificateRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/patients/{patient}/certificates: a certificate draft, with clinical.documents (RN-PRO-043, RN-PRO-046). */
final readonly class DraftCertificateController
{
    public function __construct(
        private DraftCertificate $draftCertificate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(CertificateRequest $request, string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->draftCertificate->handle($this->actor->get(), new Uuid($patient), $request->certificate())], 201);
    }
}
