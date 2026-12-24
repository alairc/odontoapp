<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/**
 * A collaborator of the clinic, for the routes users/{user}/…; the body is the
 * one each route accepts.
 */
abstract class ClinicMemberFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $email = 'membro.'.bin2hex(random_bytes(4)).'@clinica.example';
        $user = IdentityInput::collaboratorOf($clinicId, $titular, $email);

        return new CrossTenantCall(['user' => $user->value], $this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function payload(): array;
}
