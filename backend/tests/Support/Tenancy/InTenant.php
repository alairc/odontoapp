<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use DateTimeZone;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Runs test code inside a clinic's tenant, as a request of that clinic would. */
final class InTenant
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function run(Uuid $clinicId, callable $work, string $timeZone = 'America/Sao_Paulo'): mixed
    {
        return app(TenantContext::class)->run(new Tenant($clinicId, new DateTimeZone($timeZone)), $work);
    }
}
