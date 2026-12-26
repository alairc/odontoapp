<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * One installment of a plan's account: its number, value, due date and
 * expected method, the "invoice issued" mark (RN-FIN-012) and its payments,
 * of which only the ones not reversed count (RN-FIN-013, RN-FIN-014).
 */
final readonly class Installment
{
    /**
     * @param  list<Payment>  $payments  oldest first
     */
    public function __construct(
        public Uuid $id,
        public int $number,
        public InstallmentLine $line,
        public bool $invoiceIssued,
        public array $payments,
    ) {}

    /** Σ payments not reversed. */
    public function paid(): Money
    {
        $valid = array_filter($this->payments, static fn (Payment $payment): bool => ! $payment->isReversed());

        return Money::sum(...array_map(static fn (Payment $payment): Money => $payment->amount, array_values($valid)));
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

    public function payment(Uuid $paymentId): ?Payment
    {
        foreach ($this->payments as $payment) {
            if ($payment->id->equals($paymentId)) {
                return $payment;
            }
        }

        return null;
    }

    public function withPayment(Payment $payment): self
    {
        return new self($this->id, $this->number, $this->line, $this->invoiceIssued, [...$this->payments, $payment]);
    }

    public function withReplacedPayment(Payment $replacement): self
    {
        $payments = array_map(
            static fn (Payment $payment): Payment => $payment->id->equals($replacement->id) ? $replacement : $payment,
            $this->payments,
        );

        return new self($this->id, $this->number, $this->line, $this->invoiceIssued, $payments);
    }

    public function withInvoiceIssued(bool $issued): self
    {
        return new self($this->id, $this->number, $this->line, $issued, $this->payments);
    }

    public function withLine(InstallmentLine $line): self
    {
        return new self($this->id, $this->number, $line, $this->invoiceIssued, $this->payments);
    }
}
