<?php

declare(strict_types=1);

namespace Tests\Support\Authorization\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** POST users/invitations: a valid invitation of a collaborator, to a new address each time. */
final class InviteUserFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall([], [
            'email' => 'convite.'.bin2hex(random_bytes(4)).'@clinica.example',
            'name' => 'Joana Lima',
            'kind' => 'collaborator',
        ]);
    }
}
