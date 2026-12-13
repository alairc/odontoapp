<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The situation of an account (RN-IAM-005). Subscriptions owns it and arrives in
 * phase 3; until then every account is active (D-033).
 */
interface AccountStatusReader
{
    public function statusOf(Uuid $clinicId): AccountStatus;
}
