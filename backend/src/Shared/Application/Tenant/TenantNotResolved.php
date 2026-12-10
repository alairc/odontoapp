<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Tenant;

use LogicException;

/**
 * Account data was reached with no clinic in the TenantContext. A programming
 * error (a route or job that forgot to resolve the tenant), never shown as a
 * domain error: the request fails closed with 500.
 */
final class TenantNotResolved extends LogicException
{
    public static function forClinicId(): self
    {
        return new self('No clinic in the TenantContext: account data needs a resolved tenant (ADR-0004).');
    }
}
