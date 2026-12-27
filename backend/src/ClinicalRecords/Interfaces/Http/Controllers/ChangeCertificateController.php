<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Certificates\ChangeCertificate;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\CertificateRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/certificates/{certificate}: changes a certificate draft, with clinical.documents (RN-PRO-046). */
final readonly class ChangeCertificateController
{
    public function __construct(
        private ChangeCertificate $changeCertificate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(CertificateRequest $request, string $certificate): JsonResponse
    {
        return new JsonResponse(['data' => $this->changeCertificate->handle($this->actor->get(), new Uuid($certificate), $request->version(), $request->certificate())]);
    }
}
