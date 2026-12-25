<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Clinics\Application\Logo\IssueClinicLogoLink;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** GET /api/v1/clinic/logo/link: a 5-minute link to the logo image (ADR-0017 §3). */
final readonly class ClinicLogoLinkController
{
    public function __construct(
        private IssueClinicLogoLink $issueLink,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->issueLink->handle($this->actor->get())]);
    }
}
