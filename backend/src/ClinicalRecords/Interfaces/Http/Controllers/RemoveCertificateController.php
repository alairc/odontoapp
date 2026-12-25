<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Certificates\RemoveCertificate;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/certificates/{certificate}: removes a certificate draft (RN-PRO-046). */
final readonly class RemoveCertificateController
{
    public function __construct(
        private RemoveCertificate $removeCertificate,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $input, string $certificate): Response
    {
        $this->removeCertificate->handle($this->actor->get(), new Uuid($certificate), $input->version());

        return new Response(status: 204);
    }
}
