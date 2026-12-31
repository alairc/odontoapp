<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\ValueObject\BilledParty;
use OdontoApp\Subscriptions\Domain\ValueObject\BillingCycle;

/**
 * The invoice of one cycle (RN-ASS-051). It copies the plan, the price and the
 * fiscal data of the day of the issue, and is never deleted: it is paid,
 * cancelled or discounted, always with its history (RN-ASS-053, RN-ASS-054).
 *
 * Every day here is midnight UTC of the calendar of the clinic (TrialPeriod::day).
 */
final class Invoice extends AggregateRoot
{
    /** RN-ASS-051: due 5 days after the issue. */
    public const int DAYS_TO_PAY = 5;

    /** RN-ASS-060, RN-ASS-061: 10 days of grace; on the 11th the account is blocked. */
    public const int DAYS_OF_GRACE = 10;

    private ?ReversedPayment $reversed = null;

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $subscriptionId,
        private readonly int $number,
        private readonly Uuid $planId,
        private readonly string $planName,
        private readonly int $planVersion,
        private readonly DateTimeImmutable $periodStartsOn,
        private readonly DateTimeImmutable $periodEndsOn,
        private readonly Money $price,
        private Money $discount,
        private ?string $discountReason,
        private readonly DateTimeImmutable $issuedOn,
        private readonly DateTimeImmutable $dueOn,
        private readonly BilledParty $billedTo,
        private InvoiceStatus $status,
        private ?InvoicePayment $payment,
        private ?DateTimeImmutable $cancelledOn,
        private ?string $cancellationReason,
        private ?FiscalNote $fiscalNote,
    ) {}

    public static function issue(
        Uuid $id,
        Uuid $clinicId,
        Uuid $subscriptionId,
        int $number,
        Uuid $planId,
        string $planName,
        int $planVersion,
        Money $price,
        BillingCycle $cycle,
        DateTimeImmutable $issuedOn,
        BilledParty $billedTo,
    ): self {
        return new self(
            $id, $clinicId, $subscriptionId, $number, $planId, $planName, $planVersion, $cycle->startsOn, $cycle->endsOn,
            $price, Money::zero(), null, $issuedOn, $issuedOn->modify('+'.self::DAYS_TO_PAY.' days'), $billedTo, InvoiceStatus::Open, null, null, null, null,
        );
    }

    /** Rebuilds a stored invoice (repository only). */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $subscriptionId,
        int $number,
        Uuid $planId,
        string $planName,
        int $planVersion,
        DateTimeImmutable $periodStartsOn,
        DateTimeImmutable $periodEndsOn,
        Money $price,
        Money $discount,
        ?string $discountReason,
        DateTimeImmutable $issuedOn,
        DateTimeImmutable $dueOn,
        BilledParty $billedTo,
        InvoiceStatus $status,
        ?InvoicePayment $payment,
        ?DateTimeImmutable $cancelledOn,
        ?string $cancellationReason,
        ?FiscalNote $fiscalNote,
        int $version,
    ): self {
        $invoice = new self(
            $id, $clinicId, $subscriptionId, $number, $planId, $planName, $planVersion, $periodStartsOn, $periodEndsOn,
            $price, $discount, $discountReason, $issuedOn, $dueOn, $billedTo, $status, $payment, $cancelledOn, $cancellationReason, $fiscalNote,
        );
        $invoice->restoreVersion($version);

        return $invoice;
    }

    /** What the clinic owes: the price less the discount. */
    public function amount(): Money
    {
        return $this->price->subtract($this->discount);
    }

    /**
     * RN-ASS-054. The discount is of the invoice, so a new one takes the place of
     * the earlier. It never reaches the whole price: to exempt, cancel.
     *
     * @throws DomainException INVOICE_NOT_OPEN, DISCOUNT_INVALID or DISCOUNT_TOO_HIGH
     */
    public function grantDiscount(Money $discount, string $reason): void
    {
        $this->assertOpen('Só uma fatura em aberto recebe desconto.');

        if (! $discount->isPositive()) {
            throw self::invalid('DISCOUNT_INVALID', 'Informe o desconto em reais, por exemplo 50,00.', 'discount');
        }

        if (! $discount->lessThan($this->price)) {
            throw self::invalid('DISCOUNT_TOO_HIGH', 'O desconto precisa ser menor que o preço. Para isentar, cancele a fatura.', 'discount');
        }

        $this->discount = $discount;
        $this->discountReason = $reason;
    }

    /**
     * RN-ASS-053: the whole amount, never a part, never more.
     *
     * @throws DomainException INVOICE_NOT_OPEN, PAYMENT_AMOUNT_MISMATCH or PAYMENT_DATE_IN_FUTURE
     */
    public function pay(InvoicePayment $payment): void
    {
        $this->assertOpen('Só uma fatura em aberto recebe pagamento.');

        if (! $payment->amount->equals($this->amount())) {
            throw self::invalid('PAYMENT_AMOUNT_MISMATCH', 'O valor recebido precisa ser igual ao da fatura. Se o combinado foi menor, conceda antes o desconto.', 'amount');
        }

        if ($payment->paidOn > $payment->recordedOn) {
            throw self::invalid('PAYMENT_DATE_IN_FUTURE', 'A data do pagamento não pode ser futura.', 'paid_on');
        }

        $this->payment = $payment;
        $this->status = InvoiceStatus::Paid;
    }

    /**
     * RN-ASS-054: the invoice is open again, with its original due date.
     *
     * @throws DomainException INVOICE_NOT_PAID
     */
    public function reversePayment(string $reason, DateTimeImmutable $now): void
    {
        if ($this->payment === null) {
            throw DomainException::conflict('INVOICE_NOT_PAID', 'Esta fatura não tem pagamento para estornar.');
        }

        $this->reversed = new ReversedPayment($this->payment->id, $reason, $now);
        $this->payment = null;
        $this->status = InvoiceStatus::Open;
    }

    /**
     * RN-ASS-054. A paid invoice has its payment reversed first.
     *
     * @throws DomainException INVOICE_NOT_OPEN
     */
    public function cancel(string $reason, DateTimeImmutable $today): void
    {
        $this->assertOpen('Só uma fatura em aberto é cancelada. Se já foi paga, estorne antes o pagamento.');

        $this->status = InvoiceStatus::Cancelled;
        $this->cancelledOn = $today;
        $this->cancellationReason = $reason;
    }

    /**
     * RN-ASS-057. Registering again corrects the note.
     *
     * @throws DomainException INVOICE_CANCELLED
     */
    public function registerFiscalNote(FiscalNote $note): void
    {
        if ($this->status === InvoiceStatus::Cancelled) {
            throw DomainException::conflict('INVOICE_CANCELLED', 'Esta fatura foi cancelada: não recebe nota fiscal.');
        }

        $this->fiscalNote = $note;
    }

    /**
     * Whether this invoice blocks the account on a day (RN-ASS-061): past the
     * grace and, that day, not yet paid nor cancelled.
     */
    public function blocksOn(DateTimeImmutable $day): bool
    {
        $settledOn = $this->payment !== null ? $this->payment->recordedOn : $this->cancelledOn;

        return $day > self::lastDayOfGrace($this->dueOn) && ($settledOn === null || $settledOn > $day);
    }

    public static function lastDayOfGrace(DateTimeImmutable $dueOn): DateTimeImmutable
    {
        return $dueOn->modify('+'.self::DAYS_OF_GRACE.' days');
    }

    private function assertOpen(string $message): void
    {
        if ($this->status !== InvoiceStatus::Open) {
            throw DomainException::conflict('INVOICE_NOT_OPEN', $message);
        }
    }

    private static function invalid(string $code, string $message, string $field): DomainException
    {
        return DomainException::businessRule($code, $message, new Violation($code, $message, $field));
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function subscriptionId(): Uuid
    {
        return $this->subscriptionId;
    }

    public function number(): int
    {
        return $this->number;
    }

    public function planId(): Uuid
    {
        return $this->planId;
    }

    public function planName(): string
    {
        return $this->planName;
    }

    public function planVersion(): int
    {
        return $this->planVersion;
    }

    public function periodStartsOn(): DateTimeImmutable
    {
        return $this->periodStartsOn;
    }

    public function periodEndsOn(): DateTimeImmutable
    {
        return $this->periodEndsOn;
    }

    public function price(): Money
    {
        return $this->price;
    }

    public function discount(): Money
    {
        return $this->discount;
    }

    public function discountReason(): ?string
    {
        return $this->discountReason;
    }

    public function issuedOn(): DateTimeImmutable
    {
        return $this->issuedOn;
    }

    public function dueOn(): DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function billedTo(): BilledParty
    {
        return $this->billedTo;
    }

    public function status(): InvoiceStatus
    {
        return $this->status;
    }

    public function payment(): ?InvoicePayment
    {
        return $this->payment;
    }

    /** The payment reversed since the invoice was read, for the repository. */
    public function reversedPayment(): ?ReversedPayment
    {
        return $this->reversed;
    }

    public function cancelledOn(): ?DateTimeImmutable
    {
        return $this->cancelledOn;
    }

    public function cancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function fiscalNote(): ?FiscalNote
    {
        return $this->fiscalNote;
    }
}
