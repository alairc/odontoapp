<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Tenancy;

use DateTimeZone;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The clinic of the current request or job (ADR-0004 §2 and §3). One instance per
 * process: filled from the authenticated user (ResolveTenant middleware) or from
 * the event a job delivers, and emptied at the end.
 *
 * Fails closed: without a tenant, clinicId() throws and the database session has
 * no app.clinic_id, so RLS returns no row. A request never switches clinics.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    public function __construct(private readonly TenantSession $session) {}

    public function enter(Tenant $tenant): void
    {
        if ($this->tenant !== null) {
            throw new TenantNotResolved('A tenant is already active; leave it before entering another.');
        }

        $this->session->bind($tenant->clinicId);
        $this->tenant = $tenant;
    }

    /**
     * Writes the current clinic again on a connection that has just opened or
     * reconnected (the setting lives in the database session and dies with it).
     */
    public function reapply(): void
    {
        if ($this->tenant !== null) {
            $this->session->bind($this->tenant->clinicId);
        }
    }

    /** Safe to call without a tenant: workers call it between jobs. */
    public function leave(): void
    {
        try {
            $this->session->clear();
        } finally {
            $this->tenant = null;
        }
    }

    /**
     * Runs the work inside the tenant and always leaves it afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function run(Tenant $tenant, callable $work): mixed
    {
        $this->enter($tenant);

        try {
            return $work();
        } finally {
            $this->leave();
        }
    }

    public function isActive(): bool
    {
        return $this->tenant !== null;
    }

    /**
     * @throws TenantNotResolved without a tenant
     */
    public function tenant(): Tenant
    {
        return $this->tenant ?? throw new TenantNotResolved('No tenant: this code needs the clinic of the authenticated user or of the event.');
    }

    /**
     * @throws TenantNotResolved without a tenant
     */
    public function clinicId(): Uuid
    {
        return $this->tenant()->clinicId;
    }

    /** The clinic's time zone, or the default one outside a tenant (RN-GER-003). */
    public function timeZone(): DateTimeZone
    {
        return $this->tenant !== null ? $this->tenant->timeZone : new DateTimeZone(Clock::DEFAULT_TIME_ZONE);
    }
}
