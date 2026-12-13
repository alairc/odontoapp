<?php

declare(strict_types=1);

namespace Tests\Support\Backoffice;

use DateTimeImmutable;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The backoffice session of one "browser", in memory, for the use case tests.
 * The real one (Laravel session and guard) is covered over HTTP.
 */
final class InMemoryOperatorSession implements OperatorSession
{
    public ?Uuid $pending = null;

    public ?DateTimeImmutable $pendingAt = null;

    public ?Uuid $operator = null;

    public ?DateTimeImmutable $loggedInAt = null;

    public ?DateTimeImmutable $lastActivityAt = null;

    public int $ended = 0;

    public function beginLogin(Uuid $operatorId, DateTimeImmutable $at): void
    {
        $this->pending = $operatorId;
        $this->pendingAt = $at;
    }

    public function pendingOperator(DateTimeImmutable $now): ?Uuid
    {
        return $this->pending;
    }

    public function completeLogin(Uuid $operatorId, DateTimeImmutable $at): void
    {
        $this->pending = null;
        $this->operator = $operatorId;
        $this->loggedInAt = $at;
        $this->lastActivityAt = $at;
    }

    public function operator(): ?Uuid
    {
        return $this->operator;
    }

    public function loggedInAt(): ?DateTimeImmutable
    {
        return $this->loggedInAt;
    }

    public function lastActivityAt(): ?DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function touch(DateTimeImmutable $at): void
    {
        $this->lastActivityAt = $at;
    }

    public function end(): void
    {
        $this->pending = null;
        $this->pendingAt = null;
        $this->operator = null;
        $this->loggedInAt = null;
        $this->lastActivityAt = null;
        $this->ended++;
    }
}
