<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use OdontoApp\IdentityAccess\Application\Port\AccountStatusReader;
use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Every account in the given situation, standing in for Subscriptions (D-033). */
final readonly class FixedAccountStatus implements AccountStatusReader
{
    public function __construct(private AccountStatus $status) {}

    public static function bind(AccountStatus $status): void
    {
        app()->instance(AccountStatusReader::class, new self($status));
    }

    public function statusOf(Uuid $clinicId): AccountStatus
    {
        return $this->status;
    }
}
