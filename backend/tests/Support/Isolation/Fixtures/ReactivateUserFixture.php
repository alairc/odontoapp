<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\IdentityAccess\Application\RemoveUser\RemoveUser;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Tenancy\InTenant;

/** POST users/{user}/reactivation: a collaborator the titular removed. */
final class ReactivateUserFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $user = IdentityInput::collaboratorOf($clinicId, $titular, 'removido.'.bin2hex(random_bytes(4)).'@clinica.example');
        // actor() enters the clinic itself: build it before entering.
        $actor = IdentityInput::actor($clinicId, $titular);
        InTenant::run($clinicId, fn () => app(RemoveUser::class)->handle($actor, $user));

        return new CrossTenantCall(['user' => $user->value]);
    }
}
