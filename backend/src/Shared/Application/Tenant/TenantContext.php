<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Tenant;

use DateTimeZone;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The account (clinic) the current request or job works for (ADR-0004 §2).
 *
 * Filled once per request from the authenticated user, or per job from the
 * event, never from a request parameter. Repositories of account data require
 * it; there is no "without tenant" path for the application role.
 */
interface TenantContext
{
    public function hasClinic(): bool;

    /**
     * @throws TenantNotResolved when no clinic was entered (fail closed)
     */
    public function clinicId(): Uuid;

    /** The clinic's time zone (RN-GER-003), or the default when there is no clinic. */
    public function timeZone(): DateTimeZone;
}
