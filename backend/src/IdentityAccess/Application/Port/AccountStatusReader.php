<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

/** The situation of the clinic of the TenantContext, now (RN-IAM-005). Subscriptions owns it (ADR-0013 §4). */
interface AccountStatusReader
{
    public function current(): AccountSituation;
}
