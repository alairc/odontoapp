<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\LogoInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** GET clinic/logo/{logo}/content: the clinic's PNG logo, with a valid link (sent in the body, read like the query). */
final class ClinicLogoContentFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $logo = LogoInput::stored($clinicId, $titular);

        return new CrossTenantCall(['logo' => $logo->id->value], LogoInput::link($logo->id));
    }
}
