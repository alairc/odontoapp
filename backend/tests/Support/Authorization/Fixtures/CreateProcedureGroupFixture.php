<?php

declare(strict_types=1);

namespace Tests\Support\Authorization\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** POST procedure-groups: a new procedure group (RN-CAT-001). */
final class CreateProcedureGroupFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall([], ['name' => 'Harmonização '.bin2hex(random_bytes(3))]);
    }
}
