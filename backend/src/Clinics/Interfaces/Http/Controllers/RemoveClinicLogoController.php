<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\Clinics\Application\Logo\RemoveClinicLogo;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** DELETE /api/v1/clinic/logo: the titular removes the logo (204, D-082). */
final readonly class RemoveClinicLogoController
{
    public function __construct(
        private RemoveClinicLogo $removeLogo,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): Response
    {
        $this->removeLogo->handle($this->actor->get());

        return new Response(status: 204);
    }
}
