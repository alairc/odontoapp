<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

/**
 * Creates, for one API route with a resource parameter, a resource of the clinic
 * that is active when it runs (the probe enters clinic B first), and says how to
 * call the route for it. Fictitious data only.
 */
interface CrossTenantFixture
{
    public function create(): CrossTenantCall;
}
