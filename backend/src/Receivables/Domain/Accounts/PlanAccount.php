<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use DateTimeImmutable;
use OdontoApp\Receivables\Domain\ValueObject\AccountCancellation;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Receivables\Domain\ValueObject\PaymentReversal;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What a patient owes for an approved plan (PRD-006 §3): opened from the
 * approval with its installments, which sum exactly the plan's value
 * (RN-FIN-001, RN-FIN-003). The id is the plan's. With a down payment, the
 * first installment is paid on the approval date (RN-FIN-004). Then payments
 * are recorded, partial or whole, and reversed (RN-FIN-010 to RN-FIN-014);
 * an installment not paid may change its due date and expected method
 * (RN-FIN-007), and any of them its invoice mark (RN-FIN-012).
 *
 * Cancelling the plan cancels the installments not settled and keeps the
 * paid ones (RN-PLA-040): nothing is left open, and payments no longer
 * change (T-291). An amendment changes the value and only the installments
 * not paid (RN-PLA-030, RN-PLA-033).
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
        private readonly Uuid $priceTableId,
        private Money $total,
        private readonly DateTimeImmutable $approvedOn,
        private readonly Uuid $approvedBy,
        private array $installments,
        private readonly DateTimeImmutable $openedAt,
        private ?AccountCancellation $cancellation = null,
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
        Uuid $priceTableId,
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

        return new self($planId, $clinicId, $patientId, $planNumber, $responsibleId, $priceTableId, $total, $approvedOn, $approvedBy, $installments, $at);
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
        Uuid $priceTableId,
        Money $total,
        DateTimeImmutable $approvedOn,
        Uuid $approvedBy,
        array $installments,
        DateTimeImmutable $openedAt,
        ?AccountCancellation $cancellation,
        int $version,
    ): self {
        $account = new self($planId, $clinicId, $patientId, $planNumber, $responsibleId, $priceTableId, $total, $approvedOn, $approvedBy, $installments, $openedAt, $cancellation);
        $account->restoreVersion($version);

        return $account;
    }

    /**
     * Records a payment of an installment (RN-FIN-010, RN-FIN-013): a positive
     * value up to its balance, paid today or before but not before the
     * approval; before the due date is fine. Every broken rule at once.
     *
     * @throws DomainException ACCOUNT_CANCELLED, INSTALLMENT_NOT_FOUND, or VALIDATION_FAILED with PAYMENT_AMOUNT_INVALID, PAYMENT_EXCEEDS_BALANCE, PAYMENT_DATE_IN_FUTURE or PAYMENT_DATE_BEFORE_APPROVAL
     */
    public function recordPayment(Uuid $installmentId, Payment $payment, DateTimeImmutable $today): Installment
    {
        $this->assertNotCancelled();
        $installment = $this->installment($installmentId);
        $violations = [];

        if (! $payment->amount->isPositive()) {
            $violations[] = new Violation('PAYMENT_AMOUNT_INVALID', 'Informe um valor maior que zero.', 'amount_cents');
        } elseif ($payment->amount->greaterThan($installment->balance())) {
            $violations[] = new Violation('PAYMENT_EXCEEDS_BALANCE', 'O valor é maior que o saldo da parcela.', 'amount_cents');
        }

        $paidOn = $payment->paidOn->format('Y-m-d');

        if ($paidOn > $today->format('Y-m-d')) {
            $violations[] = new Violation('PAYMENT_DATE_IN_FUTURE', 'A data do pagamento não pode ser futura.', 'paid_on');
        } elseif ($paidOn < $this->approvedOn->format('Y-m-d')) {
            $violations[] = new Violation('PAYMENT_DATE_BEFORE_APPROVAL', 'A data do pagamento não pode ser anterior à aprovação do plano.', 'paid_on');
        }

        if ($violations !== []) {
            throw DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', ...$violations);
        }

        return $this->replace($installment->withPayment($payment));
    }

    /**
     * Reverses a whole payment, never deleting it (RN-FIN-014).
     *
     * @return array{Installment, Payment} the installment and the payment, both after the reversal
     *
     * @throws DomainException ACCOUNT_CANCELLED, PAYMENT_NOT_FOUND or PAYMENT_ALREADY_REVERSED
     */
    public function reversePayment(Uuid $paymentId, PaymentReversal $reversal): array
    {
        $this->assertNotCancelled();

        foreach ($this->installments as $installment) {
            $payment = $installment->payment($paymentId);

            if ($payment === null) {
                continue;
            }

            if ($payment->isReversed()) {
                throw DomainException::conflict('PAYMENT_ALREADY_REVERSED', 'Este pagamento já foi estornado.');
            }

            $reversed = $payment->reversed($reversal);

            return [$this->replace($installment->withReplacedPayment($reversed)), $reversed];
        }

        throw DomainException::notFound('PAYMENT_NOT_FOUND', 'Pagamento não encontrado.');
    }

    /**
     * A payment of the account, reversed or not, with its installment; also
     * of a cancelled account (RN-FIN-016).
     *
     * @return array{Installment, Payment}
     *
     * @throws DomainException PAYMENT_NOT_FOUND
     */
    public function payment(Uuid $paymentId): array
    {
        foreach ($this->installments as $installment) {
            $payment = $installment->payment($paymentId);

            if ($payment !== null) {
                return [$installment, $payment];
            }
        }

        throw DomainException::notFound('PAYMENT_NOT_FOUND', 'Pagamento não encontrado.');
    }

    /**
     * Marks whether the invoice of an installment was issued, at any time (RN-FIN-012).
     *
     * @throws DomainException INSTALLMENT_NOT_FOUND
     */
    public function markInvoice(Uuid $installmentId, bool $issued): Installment
    {
        return $this->replace($this->installment($installmentId)->withInvoiceIssued($issued));
    }

    /**
     * Changes the due date and the expected method of an installment not paid
     * (RN-FIN-007); its value only changes by amendment (RN-PLA-033).
     *
     * @throws DomainException VERSION_CONFLICT, ACCOUNT_CANCELLED, INSTALLMENT_NOT_FOUND or INSTALLMENT_ALREADY_PAID
     */
    public function reschedule(int $seenVersion, Uuid $installmentId, DateTimeImmutable $dueDate, PaymentMethod $method): Installment
    {
        $this->assertVersion($seenVersion);
        $this->assertNotCancelled();
        $installment = $this->installment($installmentId);

        if ($installment->status() === InstallmentStatus::Paid) {
            throw DomainException::conflict('INSTALLMENT_ALREADY_PAID', 'Esta parcela já foi paga e não muda mais.');
        }

        return $this->replace($installment->withLine(new InstallmentLine($installment->line->amount, $dueDate, $method)));
    }

    /**
     * The plan was cancelled (RN-PLA-040): the installments not settled are
     * cancelled, the paid ones stay. A second time changes nothing (rule 6).
     *
     * @return list<Installment> the installments cancelled now
     */
    public function cancel(AccountCancellation $cancellation): array
    {
        if ($this->cancellation !== null) {
            return [];
        }

        $cancelled = [];
        $this->installments = array_map(static function (Installment $installment) use (&$cancelled): Installment {
            return $installment->balance()->isPositive() ? $cancelled[] = $installment->withCancellation() : $installment;
        }, $this->installments);

        $this->cancellation = $cancellation;

        return $cancelled;
    }

    /**
     * The plan's value changed by an amendment (RN-PLA-030, RN-PLA-033); paid
     * installments never change. A greater value spreads the difference evenly
     * over the installments not paid, the cents on the first of them; without
     * one, a new installment takes it, with the due date chosen and, unless
     * given, the method of the last installment. A smaller value comes out of
     * the installments not paid, from the last to the first, never below what
     * each one received; one left at zero without payments is cancelled.
     *
     * Strict, a value below what was paid is refused. Not strict, for an
     * amendment already accepted while a payment came in, every installment
     * not paid goes down to what it received and the account ends up paid
     * beyond its value (T-292).
     *
     * @param  callable(): Uuid  $newId
     *
     * @throws DomainException ACCOUNT_CANCELLED, AMENDMENT_BELOW_PAID or AMENDMENT_DUE_DATE_REQUIRED
     */
    public function amend(Money $total, ?DateTimeImmutable $newDueDate, ?PaymentMethod $newMethod, callable $newId, bool $strict = true): void
    {
        $this->assertNotCancelled();

        if ($strict && $total->lessThan($this->paid())) {
            $message = 'O novo valor fica abaixo do que já foi pago. Para devolver, cancele o plano com devolução.';

            throw DomainException::businessRule('AMENDMENT_BELOW_PAID', $message, new Violation('AMENDMENT_BELOW_PAID', $message, 'items'));
        }

        $difference = $total->cents - $this->total->cents;
        $installments = $this->installments;
        $open = array_keys(array_filter($installments, static fn (Installment $installment): bool => $installment->balance()->isPositive()));

        if ($difference > 0 && $open === []) {
            $installments[] = $this->newInstallment(new Money($difference), $newDueDate, $newMethod, $newId);
        } elseif ($difference > 0) {
            $share = intdiv($difference, count($open));
            $rest = $difference % count($open);

            foreach ($open as $position => $n) {
                $installments[$n] = $installments[$n]->withAmount($installments[$n]->line->amount->add(new Money($share + ($position === 0 ? $rest : 0))));
            }
        } elseif ($difference < 0) {
            $left = -$difference;

            foreach (array_reverse($open) as $n) {
                $cut = min($left, $installments[$n]->balance()->cents);
                $left -= $cut;
                $installment = $installments[$n]->withAmount($installments[$n]->line->amount->subtract(new Money($cut)));
                $installments[$n] = $installment->line->amount->isZero() && $installment->payments === [] ? $installment->withCancellation() : $installment;
            }
        }

        $this->installments = array_values($installments);
        $this->total = $total;
    }

    /**
     * @param  callable(): Uuid  $newId
     *
     * @throws DomainException AMENDMENT_DUE_DATE_REQUIRED
     */
    private function newInstallment(Money $amount, ?DateTimeImmutable $dueDate, ?PaymentMethod $method, callable $newId): Installment
    {
        if ($dueDate === null) {
            $message = 'Todas as parcelas estão pagas: informe o vencimento da nova parcela.';

            throw DomainException::businessRule('AMENDMENT_DUE_DATE_REQUIRED', $message, new Violation('AMENDMENT_DUE_DATE_REQUIRED', $message, 'new_installment.due_date'));
        }

        $last = $this->installments[count($this->installments) - 1];

        return new Installment($newId(), $last->number + 1, new InstallmentLine($amount, $dueDate, $method ?? $last->line->method), false, []);
    }

    /**
     * @throws DomainException ACCOUNT_CANCELLED
     */
    public function assertNotCancelled(): void
    {
        if ($this->cancellation !== null) {
            throw DomainException::conflict('ACCOUNT_CANCELLED', 'O plano foi cancelado e as parcelas não mudam mais.');
        }
    }

    public function cancellation(): ?AccountCancellation
    {
        return $this->cancellation;
    }

    /**
     * @throws DomainException INSTALLMENT_NOT_FOUND
     */
    public function installment(Uuid $installmentId): Installment
    {
        foreach ($this->installments as $installment) {
            if ($installment->id->equals($installmentId)) {
                return $installment;
            }
        }

        throw DomainException::notFound('INSTALLMENT_NOT_FOUND', 'Parcela não encontrada.');
    }

    /** Σ payments of the installments, reversed ones left out. */
    public function paid(): Money
    {
        return Money::sum(...array_map(static fn (Installment $installment): Money => $installment->paid(), $this->installments));
    }

    /** The plan's value less what was paid (RN-FIN-021); nothing once cancelled (RN-PLA-040). */
    public function openAmount(): Money
    {
        return $this->cancellation === null ? $this->total->subtract($this->paid()) : Money::zero();
    }

    /** Nothing left to pay (RN-FIN-021); a cancelled plan is not settled (RN-PLA-023). */
    public function isSettled(): bool
    {
        return $this->cancellation === null && ! $this->openAmount()->isPositive();
    }

    /**
     * The installments overdue today in the clinic (RN-FIN-020).
     *
     * @return list<Installment>
     */
    public function overdue(DateTimeImmutable $today): array
    {
        return array_values(array_filter($this->installments, static fn (Installment $installment): bool => $installment->isOverdue($today)));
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

    public function priceTableId(): Uuid
    {
        return $this->priceTableId;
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

    private function replace(Installment $changed): Installment
    {
        $this->installments = array_map(
            static fn (Installment $installment): Installment => $installment->id->equals($changed->id) ? $changed : $installment,
            $this->installments,
        );

        return $changed;
    }
}
