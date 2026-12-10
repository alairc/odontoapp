<?php

declare(strict_types=1);

namespace Tests\Support\Isolation;

/**
 * The fixture of every API route with a resource parameter, keyed by
 * "METHOD uri" exactly as `php artisan route:list` shows it. The S-02 test fails
 * for a route missing here, so a module that adds such a route adds its fixture
 * in the same change (RN-IAM-001).
 */
final class CrossTenantFixtures
{
    /**
     * @return array<string, class-string<CrossTenantFixture>>
     */
    public static function all(): array
    {
        return [
            // Phase 1 has no business route yet.
        ];
    }
}
