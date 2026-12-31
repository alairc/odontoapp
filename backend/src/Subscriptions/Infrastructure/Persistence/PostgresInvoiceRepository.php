<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalNote;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoicePayment;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceRepository;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;
use OdontoApp\Subscriptions\Domain\Invoice\PaymentMethod;
use OdontoApp\Subscriptions\Domain\ValueObject\BilledParty;
use stdClass;

/** subscriptions.invoices and invoice_payments under RLS, on the backoffice role. */
final readonly class PostgresInvoiceRepository implements InvoiceRepository
{
    public const string TABLE = 'subscriptions.invoices';

    public const string PAYMENTS = 'subscriptions.invoice_payments';

    public function __construct(private DatabaseManager $db, private Clock $clock) {}

    public function nextNumber(): int
    {
        return (int) $this->db->connection()->scalar("select nextval('subscriptions.invoice_numbers')");
    }

    public function getForUpdate(Uuid $id): Invoice
    {
        $row = $this->db->connection()->table(self::TABLE)->where('invoice_id', $id->value)->lockForUpdate()->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('INVOICE_NOT_FOUND', 'Fatura não encontrada.');
        }

        $payment = $this->db->connection()->table(self::PAYMENTS)->where('invoice_id', $id->value)->whereNull('reversed_at')->first();

        return self::restore($row, $payment);
    }

    public function all(): array
    {
        $payments = $this->db->connection()->table(self::PAYMENTS)->whereNull('reversed_at')->get()->keyBy('invoice_id');
        $invoices = [];

        foreach ($this->db->connection()->table(self::TABLE)->orderBy('period_starts_on')->get() as $row) {
            /** @var stdClass $row */
            $invoices[] = self::restore($row, $payments->get($row->invoice_id));
        }

        return $invoices;
    }

    public function save(Invoice $invoice): void
    {
        $table = $this->db->connection()->table(self::TABLE);
        $note = $invoice->fiscalNote();
        $now = Timestamp::of($this->clock->now());
        $row = [
            'discount_cents' => $invoice->discount()->cents,
            'discount_reason' => $invoice->discountReason(),
            'status' => $invoice->status()->value,
            'cancelled_on' => $invoice->cancelledOn()?->format('Y-m-d'),
            'cancellation_reason' => $invoice->cancellationReason(),
            'fiscal_note_number' => $note?->number->value,
            'fiscal_note_issued_on' => $note?->issuedOn->format('Y-m-d'),
            'fiscal_note_pdf_id' => $note?->pdf?->value,
            'fiscal_note_xml_id' => $note?->xml?->value,
            'version' => $invoice->version() + 1,
            'updated_at' => $now,
        ];

        if ($invoice->version() === 0) {
            $table->insert([
                ...$row,
                'invoice_id' => $invoice->id()->value,
                'clinic_id' => $invoice->clinicId()->value,
                'subscription_id' => $invoice->subscriptionId()->value,
                'number' => $invoice->number(),
                'plan_id' => $invoice->planId()->value,
                'plan_name' => $invoice->planName(),
                'plan_version' => $invoice->planVersion(),
                'period_starts_on' => $invoice->periodStartsOn()->format('Y-m-d'),
                'period_ends_on' => $invoice->periodEndsOn()->format('Y-m-d'),
                'price_cents' => $invoice->price()->cents,
                'issued_on' => $invoice->issuedOn()->format('Y-m-d'),
                'due_on' => $invoice->dueOn()->format('Y-m-d'),
                'billed_to' => json_encode($invoice->billedTo()->toArray(), JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
        } elseif ($table->where('invoice_id', $invoice->id()->value)->where('version', $invoice->version())->update($row) !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $this->savePayment($invoice);
        $invoice->markPersisted();
    }

    private function savePayment(Invoice $invoice): void
    {
        $payments = $this->db->connection()->table(self::PAYMENTS);
        $reversed = $invoice->reversedPayment();

        if ($reversed !== null) {
            $payments->clone()->where('payment_id', $reversed->paymentId->value)->whereNull('reversed_at')
                ->update(['reversed_at' => Timestamp::of($reversed->reversedAt), 'reversal_reason' => $reversed->reason]);
        }

        $payment = $invoice->payment();

        // A payment already stored never changes.
        if ($payment !== null && $payments->clone()->where('payment_id', $payment->id->value)->doesntExist()) {
            $payments->insert([
                'payment_id' => $payment->id->value,
                'clinic_id' => $invoice->clinicId()->value,
                'invoice_id' => $invoice->id()->value,
                'paid_on' => $payment->paidOn->format('Y-m-d'),
                'method' => $payment->method->value,
                'amount_cents' => $payment->amount->cents,
                'note' => $payment->note,
                'recorded_on' => $payment->recordedOn->format('Y-m-d'),
                'recorded_at' => Timestamp::of($payment->recordedAt),
            ]);
        }
    }

    private static function restore(stdClass $row, ?stdClass $payment): Invoice
    {
        return Invoice::restore(
            new Uuid($row->invoice_id),
            new Uuid($row->clinic_id),
            new Uuid($row->subscription_id),
            $row->number,
            new Uuid($row->plan_id),
            $row->plan_name,
            $row->plan_version,
            Timestamp::parse($row->period_starts_on),
            Timestamp::parse($row->period_ends_on),
            Money::fromCents($row->price_cents),
            Money::fromCents($row->discount_cents),
            $row->discount_reason,
            Timestamp::parse($row->issued_on),
            Timestamp::parse($row->due_on),
            self::billedTo($row->billed_to),
            InvoiceStatus::from($row->status),
            $payment === null ? null : new InvoicePayment(
                new Uuid($payment->payment_id),
                Timestamp::parse($payment->paid_on),
                PaymentMethod::from($payment->method),
                Money::fromCents($payment->amount_cents),
                $payment->note,
                Timestamp::parse($payment->recorded_on),
                Timestamp::parse($payment->recorded_at),
            ),
            Timestamp::parseNullable($row->cancelled_on),
            $row->cancellation_reason,
            $row->fiscal_note_number === null ? null : new FiscalNote(
                new FreeText($row->fiscal_note_number, FiscalNote::NUMBER_MAX),
                Timestamp::parse($row->fiscal_note_issued_on),
                $row->fiscal_note_pdf_id === null ? null : new Uuid($row->fiscal_note_pdf_id),
                $row->fiscal_note_xml_id === null ? null : new Uuid($row->fiscal_note_xml_id),
            ),
            $row->version,
        );
    }

    public static function billedTo(string $json): BilledParty
    {
        /** @var array{type: string, legalName: string, document: string, municipalRegistration: ?string, address: array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}, email: string} $data */
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return new BilledParty(...$data);
    }
}
