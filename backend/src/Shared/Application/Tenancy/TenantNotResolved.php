<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Tenancy;

use LogicException;

/**
 * Code that needs a clinic ran without one, or tried to switch clinics in the
 * middle of a request or job. A programming error: it fails closed (HTTP 500).
 */
final class TenantNotResolved extends LogicException {}
