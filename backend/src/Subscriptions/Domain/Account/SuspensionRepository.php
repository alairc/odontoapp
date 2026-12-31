<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Account;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Error\DomainException;

/** The suspensions of the current clinic. */
interface SuspensionRepository
{
    /** The one in force, its row locked until the end of the transaction. */
    public function inForce(): ?Suspension;

    /**
     * Whether the account was suspended when this day ended, or still is: the
     * same day of the calendar as Invoice::blocksOn (RN-ASS-050).
     */
    public function coversDay(DateTimeImmutable $day): bool;

    /**
     * @throws DomainException ACCOUNT_ALREADY_SUSPENDED
     */
    public function add(Suspension $suspension): void;

    public function saveLift(Suspension $suspension): void;
}
