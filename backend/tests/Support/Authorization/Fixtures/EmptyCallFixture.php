<?php

declare(strict_types=1);

namespace Tests\Support\Authorization\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;

/** A route without parameters nor body (the self-test routes). */
final class EmptyCallFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        return new CrossTenantCall([]);
    }
}
