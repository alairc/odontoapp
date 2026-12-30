<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use DateTimeImmutable;
use OdontoApp\IdentityAccess\Application\Port\AccountSituation;
use OdontoApp\IdentityAccess\Application\Port\AccountStatusReader;
use OdontoApp\IdentityAccess\Domain\AccountStatus;

/** Every account in the given situation, standing in for Subscriptions. */
final readonly class FixedAccountStatus implements AccountStatusReader
{
    public function __construct(private AccountStatus $status, private ?DateTimeImmutable $lastSuspendedAt = null) {}

    public static function bind(AccountStatus $status, ?DateTimeImmutable $lastSuspendedAt = null): void
    {
        app()->instance(AccountStatusReader::class, new self($status, $lastSuspendedAt));
    }

    public function current(): AccountSituation
    {
        return new AccountSituation($this->status, $this->lastSuspendedAt);
    }
}
