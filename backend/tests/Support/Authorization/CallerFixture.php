<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;

/**
 * A fixture of PermissionRouteProbe for a route whose use case asks more than
 * the permission of who calls (a Professional, the author of the record): it
 * chooses the caller and creates the resource for them. Without it, the probe
 * calls as a new collaborator.
 */
interface CallerFixture
{
    /** A new user of the clinic who, holding the permission, may run the use case. */
    public function caller(Uuid $clinicId, Uuid $titular): Uuid;

    public function createFor(Uuid $clinicId, Uuid $titular, Uuid $caller): CrossTenantCall;
}
