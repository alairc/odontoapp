<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ManageInvoices;

use DateTimeImmutable;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePaymentData;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoicePayment;
use OdontoApp\Subscriptions\Domain\Invoice\PaymentMethod;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;

/** Records the payment of an invoice, the whole amount (RN-ASS-053). */
#[RequiresOperator]
final readonly class RecordPayment
{
    public const int NOTE_MAX = 500;

    public function __construct(
        private InvoiceDesk $desk,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, VALIDATION_FAILED, CLINIC_NOT_FOUND, INVOICE_NOT_FOUND, INVOICE_NOT_OPEN,
     *                         PAYMENT_AMOUNT_MISMATCH or PAYMENT_DATE_IN_FUTURE
     */
    public function handle(Uuid $clinicId, Uuid $invoiceId, InvoicePaymentData $data): void
    {
        $operator = $this->operators->operatorId();
        $violations = new Violations;
        $paidOn = $violations->collect('paid_on', static fn (): DateTimeImmutable => InvoiceDesk::day($data->paidOn, 'PAYMENT_DATE_INVALID', 'Informe a data do pagamento.'));
        $method = $violations->collect('method', static fn (): PaymentMethod => PaymentMethod::tryFrom($data->method)
            ?? throw DomainException::businessRule('PAYMENT_METHOD_REQUIRED', 'Escolha a forma de pagamento.'));
        $amount = $violations->collect('amount', static fn (): Money => $data->amountCents !== null && $data->amountCents > 0
            ? Money::fromCents($data->amountCents)
            : throw DomainException::businessRule('PAYMENT_AMOUNT_INVALID', 'Informe o valor recebido em reais, por exemplo 199,90.'));
        $note = $violations->collect('note', static fn (): ?FreeText => FreeText::optional($data->note, self::NOTE_MAX));
        $violations->throwIfAny();

        /** @var DateTimeImmutable $paidOn */
        /** @var PaymentMethod $method */
        /** @var Money $amount */
        $this->desk->change($clinicId, $invoiceId, $operator, 'invoice_paid', function (Invoice $invoice, DateTimeImmutable $now) use ($paidOn, $method, $amount, $note): array {
            $invoice->pay(new InvoicePayment(Uuid::generate($this->clock), $paidOn, $method, $amount, $note?->value, TrialPeriod::day($now), $now));

            return ['paid_on' => $paidOn->format('Y-m-d'), 'method' => $method->value, 'amount_cents' => $amount->cents];
        });
    }
}
