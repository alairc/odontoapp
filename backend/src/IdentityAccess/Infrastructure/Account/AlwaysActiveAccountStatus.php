<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Account;

use OdontoApp\IdentityAccess\Application\Port\AccountStatusReader;
use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Phase 2 (D-033): accounts are born active through the backoffice and there is
 * no Subscriptions module yet, so every account is active. In phase 3 this
 * adapter is replaced by a projection of the subscriptions' situation (ADR-0002 §4).
 */
final class AlwaysActiveAccountStatus implements AccountStatusReader
{
    public function statusOf(Uuid $clinicId): AccountStatus
    {
        return AccountStatus::Active;
    }
}
