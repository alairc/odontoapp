<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Time;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * The Clock bound in the container: a SystemClock in the time zone of the
 * clinic in the TenantContext (RN-GER-003), read at every call. A service built
 * before the tenant was resolved still reads the right zone.
 */
final readonly class TenantClock implements Clock
{
    public function __construct(private TenantContext $tenant) {}

    public function now(): DateTimeImmutable
    {
        return $this->system()->now();
    }

    public function today(): DateTimeImmutable
    {
        return $this->system()->today();
    }

    public function timeZone(): DateTimeZone
    {
        return $this->tenant->timeZone();
    }

    public function inTimeZone(DateTimeZone $timeZone): Clock
    {
        return new SystemClock($timeZone);
    }

    private function system(): SystemClock
    {
        return new SystemClock($this->tenant->timeZone());
    }
}
