<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Every login attempt to the backoffice, with the IP (RN-BKO-006). */
interface LoginAttemptLog
{
    /**
     * @param  string  $email  as typed, lower-cased
     * @param  Uuid|null  $operatorId  null when the e-mail is not an operator's
     */
    public function record(string $email, ?Uuid $operatorId, string $ip, LoginOutcome $outcome, DateTimeImmutable $at): void;
}
