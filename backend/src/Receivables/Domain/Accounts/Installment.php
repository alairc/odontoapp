<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One installment of a plan's account: its number, value, due date and
 * expected method, the "invoice issued" mark (RN-FIN-012) and its payments.
 */
final readonly class Installment
{
    /**
     * @param  list<Payment>  $payments
     */
    public function __construct(
        public Uuid $id,
        public int $number,
        public InstallmentLine $line,
        public bool $invoiceIssued,
        public array $payments,
    ) {}

    public function paid(): Money
    {
        return Money::sum(...array_map(static fn (Payment $payment): Money => $payment->amount, $this->payments));
    }

    /** What is still to receive. */
    public function balance(): Money
    {
        return $this->line->amount->subtract($this->paid());
    }

    public function status(): InstallmentStatus
    {
        return match (true) {
            ! $this->balance()->isPositive() => InstallmentStatus::Paid,
            $this->paid()->isPositive() => InstallmentStatus::PartiallyPaid,
            default => InstallmentStatus::Open,
        };
    }

    /** Not settled and due before today in the clinic (RN-FIN-020). */
    public function isOverdue(DateTimeImmutable $today): bool
    {
        return $this->balance()->isPositive() && $this->line->dueDate->format('Y-m-d') < $today->format('Y-m-d');
    }
}
