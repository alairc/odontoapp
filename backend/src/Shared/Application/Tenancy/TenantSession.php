<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Tenancy;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Output port: tells the database which clinic the connection serves, so the
 * RLS policies (ADR-0004 §3) apply. Implemented over PostgreSQL's app.clinic_id.
 */
interface TenantSession
{
    public function bind(Uuid $clinicId): void;

    /** After this, the connection sees no row of any clinic (fail closed). */
    public function clear(): void;
}
