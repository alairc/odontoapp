<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

/**
 * Route parameters and a valid body for one call: a body that fails validation
 * would answer 422 before the lookup and prove nothing about isolation.
 */
final readonly class CrossTenantCall
{
    /**
     * @param  array<string, string>  $parameters
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public array $parameters,
        public array $payload = [],
    ) {}
}
