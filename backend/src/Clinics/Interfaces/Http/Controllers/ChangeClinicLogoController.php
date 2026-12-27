<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Clinics\Application\Logo\ChangeClinicLogo;
use OdontoApp\Clinics\Interfaces\Http\Requests\ClinicLogoUploadRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** POST /api/v1/clinic/logo: the titular sends the logo, multipart (D-082, ADR-0017 §2). */
final readonly class ChangeClinicLogoController
{
    public function __construct(
        private ChangeClinicLogo $changeLogo,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ClinicLogoUploadRequest $input): JsonResponse
    {
        $file = $input->upload();
        $contents = $file === null ? false : fopen($file->getRealPath(), 'rb');

        try {
            return new JsonResponse(['data' => $this->changeLogo->handle(
                $this->actor->get(),
                $contents === false ? null : $contents,
                (int) $file?->getSize(),
            )]);
        } finally {
            if (is_resource($contents)) {
                fclose($contents);
            }
        }
    }
}
