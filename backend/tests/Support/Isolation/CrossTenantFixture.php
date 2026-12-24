<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Creates, for one API route with a resource parameter, a resource of the given
 * clinic (the probe passes clinic B and its titular) and says how to call the
 * route for it. It runs outside any tenant: it enters the clinic itself, with
 * InTenant, when it writes. Fictitious data only.
 */
interface CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall;
}
