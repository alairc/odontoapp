<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The session of the backoffice, apart from the one of the application
 * (RN-BKO-001). Between the password and the second factor it holds only the
 * login in progress; the operator is logged in after the second factor
 * (RN-BKO-009).
 */
interface OperatorSession
{
    /** The password was right: the login waits for the next step. */
    public function beginLogin(Uuid $operatorId, DateTimeImmutable $at): void;

    /** The operator of the login in progress, or null (none, or older than allowed). */
    public function pendingOperator(DateTimeImmutable $now): ?Uuid;

    /** Second factor passed: a new session ID, and the operator is logged in. */
    public function completeLogin(Uuid $operatorId, DateTimeImmutable $at): void;

    /** The logged-in operator, or null. */
    public function operator(): ?Uuid;

    /** When the operator of the session logged in, or null. */
    public function loggedInAt(): ?DateTimeImmutable;

    /** The last request of the session, or null. */
    public function lastActivityAt(): ?DateTimeImmutable;

    /** Records a request of the session. */
    public function touch(DateTimeImmutable $at): void;

    /** Ends the session and the login in progress. */
    public function end(): void;
}
