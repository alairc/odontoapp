<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What a patient owes for an approved plan (PRD-006 §3): opened from the
 * approval with its installments, which sum exactly the plan's value
 * (RN-FIN-001, RN-FIN-003). The id is the plan's. With a down payment, the
 * first installment is paid on the approval date (RN-FIN-004).
 */
final class PlanAccount extends AggregateRoot
{
    /**
     * @param  list<Installment>  $installments
     */
    private function __construct(
        private readonly Uuid $planId,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private readonly string $planNumber,
        private readonly Uuid $responsibleId,
        private readonly Money $total,
        private readonly DateTimeImmutable $approvedOn,
        private readonly Uuid $approvedBy,
        private readonly array $installments,
        private readonly DateTimeImmutable $openedAt,
    ) {}

    /**
     * @param  list<InstallmentLine>  $lines
     * @param  callable(): Uuid  $newId
     *
     * @throws DomainException VALIDATION_FAILED when the installments break RN-FIN-003, RN-FIN-004 or RN-FIN-006
     */
    public static function open(
        Uuid $planId,
        Uuid $clinicId,
        Uuid $patientId,
        string $planNumber,
        Uuid $responsibleId,
        Money $total,
        DateTimeImmutable $approvedOn,
        Uuid $approvedBy,
        array $lines,
        bool $downPayment,
        callable $newId,
        DateTimeImmutable $at,
    ): self {
        InstallmentSchedule::check($total, $lines, $downPayment);
        $installments = [];

        foreach ($lines as $n => $line) {
            $payments = $downPayment && $n === 0
                ? [new Payment($newId(), $line->amount, $approvedOn, $line->method, $approvedBy, $at)]
                : [];
            $installments[] = new Installment($newId(), $n + 1, $line, false, $payments);
        }

        return new self($planId, $clinicId, $patientId, $planNumber, $responsibleId, $total, $approvedOn, $approvedBy, $installments, $at);
    }

    /**
     * @param  list<Installment>  $installments
     */
    public static function restore(
        Uuid $planId,
        Uuid $clinicId,
        Uuid $patientId,
        string $planNumber,
        Uuid $responsibleId,
        Money $total,
        DateTimeImmutable $approvedOn,
        Uuid $approvedBy,
        array $installments,
        DateTimeImmutable $openedAt,
        int $version,
    ): self {
        $account = new self($planId, $clinicId, $patientId, $planNumber, $responsibleId, $total, $approvedOn, $approvedBy, $installments, $openedAt);
        $account->restoreVersion($version);

        return $account;
    }

    /** Σ payments of the installments. */
    public function paid(): Money
    {
        return Money::sum(...array_map(static fn (Installment $installment): Money => $installment->paid(), $this->installments));
    }

    /** The plan's value less what was paid (RN-FIN-021). */
    public function openAmount(): Money
    {
        return $this->total->subtract($this->paid());
    }

    public function id(): Uuid
    {
        return $this->planId;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function patientId(): Uuid
    {
        return $this->patientId;
    }

    public function planNumber(): string
    {
        return $this->planNumber;
    }

    public function responsibleId(): Uuid
    {
        return $this->responsibleId;
    }

    public function total(): Money
    {
        return $this->total;
    }

    public function approvedOn(): DateTimeImmutable
    {
        return $this->approvedOn;
    }

    public function approvedBy(): Uuid
    {
        return $this->approvedBy;
    }

    /** @return list<Installment> by number */
    public function installments(): array
    {
        return $this->installments;
    }

    public function openedAt(): DateTimeImmutable
    {
        return $this->openedAt;
    }
}
