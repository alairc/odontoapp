<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** An open invitation of the clinic, for DELETE users/invitations/{invitation} and …/resend. */
final class PendingInvitationFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $invitation = IdentityInput::pendingInvitationOf($clinicId, $titular, 'convite.'.bin2hex(random_bytes(4)).'@clinica.example');

        return new CrossTenantCall(['invitation' => $invitation->value]);
    }
}
