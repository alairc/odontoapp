<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What other modules may read about an account, synchronously (ADR-0001 §5).
 *
 * It answers with or without a tenant: IdentityAccess needs the clinic's time
 * zone to build the tenant of a login or of a session, before any tenant exists
 * (T-068). Only the trade name and the time zone come out: no document, phone,
 * address or e-mail.
 */
interface ClinicDirectory
{
    /** Null when there is no account with this ID. */
    public function find(Uuid $clinicId): ?ClinicSummary;
}
