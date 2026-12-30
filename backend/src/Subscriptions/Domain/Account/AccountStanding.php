<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Account;

use DateTimeImmutable;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceState;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;

/**
 * Where an account is on a day (ADR-0013 §3): from the end of the trial, the
 * oldest open invoice and the suspension, never from a stored status. So a
 * routine that fails blocks nobody and frees nobody.
 *
 * Every day here is midnight UTC of the calendar of the clinic (TrialPeriod::day).
 */
final readonly class AccountStanding
{
    /**
     * @param  DateTimeImmutable|null  $trialEndsOn  null for an account without plan (RN-ASS-025)
     * @param  DateTimeImmutable|null  $oldestDueOn  the due date of the oldest open invoice
     * @param  DateTimeImmutable|null  $lastSuspendedAt  the instant of the last suspension, lifted or not
     */
    public function __construct(
        public DateTimeImmutable $today,
        public ?DateTimeImmutable $trialEndsOn = null,
        public ?DateTimeImmutable $oldestDueOn = null,
        public bool $suspended = false,
        public ?DateTimeImmutable $lastSuspendedAt = null,
    ) {}

    /** The suspension, which only an operator lifts, comes before the rest (PRD-009 §8). */
    public function state(): AccountState
    {
        return match (true) {
            $this->suspended => AccountState::Suspended,
            $this->isDelinquent() => AccountState::Delinquent,
            $this->trialDaysLeft() !== null => AccountState::Trial,
            default => AccountState::Active,
        };
    }

    /** RN-ASS-061: from the 11th day after the oldest due date. */
    public function isDelinquent(): bool
    {
        return $this->invoiceState() === InvoiceState::Delinquent;
    }

    /** RN-ASS-060: overdue, with the access still working. */
    public function isInGrace(): bool
    {
        return $this->invoiceState() === InvoiceState::InGrace;
    }

    /** The last day to pay before the block; null when nothing is overdue. */
    public function regularizeBy(): ?DateTimeImmutable
    {
        return $this->oldestDueOn !== null && ($this->isInGrace() || $this->isDelinquent()) ? Invoice::lastDayOfGrace($this->oldestDueOn) : null;
    }

    /** The first day of the block; null when not delinquent. */
    public function delinquentSince(): ?DateTimeImmutable
    {
        return $this->isDelinquent() ? $this->regularizeBy()?->modify('+1 day') : null;
    }

    /** RN-ASS-066: the first day of the block counts as 1; 0 when not delinquent. */
    public function daysDelinquent(): int
    {
        $since = $this->delinquentSince();

        return $since === null ? 0 : (int) $since->diff($this->today)->days + 1;
    }

    /** RN-ASS-042: 0 on the last day of the trial; null after it or without plan. */
    public function trialDaysLeft(): ?int
    {
        return $this->trialEndsOn !== null && $this->today <= $this->trialEndsOn ? (int) $this->today->diff($this->trialEndsOn)->days : null;
    }

    private function invoiceState(): ?InvoiceState
    {
        return $this->oldestDueOn === null ? null : InvoiceState::on(InvoiceStatus::Open, $this->oldestDueOn, $this->today);
    }
}
