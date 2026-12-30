<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Account;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;

/** An account blocked by an operator (RN-BKO-023), until another one lifts it. The row is never deleted. */
final class Suspension
{
    private ?DateTimeImmutable $liftedAt = null;

    private ?string $liftReason = null;

    /** @param  DateTimeImmutable  $suspendedAt  in the time zone of the clinic */
    public function __construct(
        public readonly Uuid $id,
        public readonly Uuid $clinicId,
        public readonly DateTimeImmutable $suspendedAt,
        public readonly string $reason,
    ) {}

    /**
     * @param  DateTimeImmutable  $now  in the time zone of the clinic
     *
     * @throws DomainException ACCOUNT_NOT_SUSPENDED
     */
    public function lift(string $reason, DateTimeImmutable $now): void
    {
        if ($this->liftedAt !== null) {
            throw self::notSuspended();
        }

        $this->liftedAt = $now;
        $this->liftReason = $reason;
    }

    public static function notSuspended(): DomainException
    {
        return DomainException::conflict('ACCOUNT_NOT_SUSPENDED', 'Esta conta não está suspensa.');
    }

    public static function alreadySuspended(): DomainException
    {
        return DomainException::conflict('ACCOUNT_ALREADY_SUSPENDED', 'Esta conta já está suspensa.');
    }

    /** The day in the calendar of the clinic. */
    public function suspendedOn(): DateTimeImmutable
    {
        return TrialPeriod::day($this->suspendedAt);
    }

    public function liftedAt(): ?DateTimeImmutable
    {
        return $this->liftedAt;
    }

    public function liftedOn(): ?DateTimeImmutable
    {
        return $this->liftedAt === null ? null : TrialPeriod::day($this->liftedAt);
    }

    public function liftReason(): ?string
    {
        return $this->liftReason;
    }
}
