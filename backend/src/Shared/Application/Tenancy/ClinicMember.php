<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Tenancy;

/**
 * Implemented by the authenticated user of the application (IdentityAccess,
 * phase 2). The TenantContext of a request comes only from here, never from a
 * request parameter (ADR-0004 §2).
 */
interface ClinicMember
{
    public function tenant(): Tenant;
}
