<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\ManageInvoices\CancelInvoice;
use OdontoApp\Subscriptions\Application\ManageInvoices\GrantDiscount;
use OdontoApp\Subscriptions\Application\ManageInvoices\RecordPayment;
use OdontoApp\Subscriptions\Application\ManageInvoices\RegisterFiscalNote;
use OdontoApp\Subscriptions\Application\ManageInvoices\ReversePayment;
use OdontoApp\Subscriptions\Application\UpdatePaymentInstructions\UpdatePaymentInstructions;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalNoteData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePage;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePaymentData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\ReversedPaymentRecord;
use OdontoApp\Subscriptions\Domain\Billing\PaymentInstructionsRepository;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceState;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresInvoiceRepository;
use stdClass;

/** AccountInvoices for the backoffice: writes through the use cases, reads through the view across accounts (T-100). */
final readonly class PostgresAccountInvoices implements AccountInvoices
{
    public const string VIEW = 'subscriptions.backoffice_invoices';

    public function __construct(
        private DatabaseManager $db,
        private ClinicDirectory $directory,
        private TenantContext $tenant,
        private Clock $clock,
        private PaymentInstructionsRepository $instructions,
        private RecordPayment $recordPayment,
        private ReversePayment $reversePayment,
        private GrantDiscount $grantDiscount,
        private CancelInvoice $cancelInvoice,
        private RegisterFiscalNote $registerFiscalNote,
        private UpdatePaymentInstructions $updateInstructions,
    ) {}

    public function search(?Uuid $clinicId, ?string $state, int $page, int $perPage): InvoicePage
    {
        $today = $this->today(new DateTimeZone(Clock::DEFAULT_TIME_ZONE));
        $query = $this->db->connection()->table(self::VIEW);

        if ($clinicId !== null) {
            $query->where('clinic_id', $clinicId->value);
        }

        if ($state !== null) {
            self::inState($query, InvoiceState::from($state), $today);
        }

        $total = $query->count();
        $rows = $query->orderByDesc('number')->forPage($page, $perPage)->get()->all();

        return new InvoicePage(array_values(array_map(static fn (stdClass $row): InvoiceRecord => self::record($row, $today), $rows)), $total);
    }

    public function inGrace(int $limit): InvoicePage
    {
        $today = $this->today(new DateTimeZone(Clock::DEFAULT_TIME_ZONE));
        $query = $this->db->connection()->table(self::VIEW);
        self::inState($query, InvoiceState::InGrace, $today);
        $total = $query->count();
        $rows = $query->orderBy('due_on')->orderBy('number')->limit($limit)->get()->all();

        return new InvoicePage(array_values(array_map(static fn (stdClass $row): InvoiceRecord => self::record($row, $today), $rows)), $total);
    }

    public function find(Uuid $invoiceId): ?InvoiceRecord
    {
        $row = $this->db->connection()->table(self::VIEW)->where('invoice_id', $invoiceId->value)->first();

        return $row instanceof stdClass ? self::record($row, $this->today($this->timeZone(new Uuid($row->clinic_id)))) : null;
    }

    public function reversals(InvoiceRecord $invoice): array
    {
        $rows = $this->tenant->run(
            new Tenant($invoice->clinicId, $this->timeZone($invoice->clinicId)),
            fn (): array => $this->db->connection()->table(PostgresInvoiceRepository::PAYMENTS)
                ->where('invoice_id', $invoice->invoiceId->value)
                ->whereNotNull('reversed_at')
                ->orderBy('reversed_at')
                ->get()->all(),
        );

        return array_values(array_map(static fn (stdClass $row): ReversedPaymentRecord => new ReversedPaymentRecord(
            Timestamp::parse($row->paid_on),
            $row->amount_cents,
            Timestamp::parse($row->reversed_at),
            $row->reversal_reason,
        ), $rows));
    }

    public function recordPayment(Uuid $clinicId, Uuid $invoiceId, InvoicePaymentData $payment): void
    {
        $this->recordPayment->handle($clinicId, $invoiceId, $payment);
    }

    public function reversePayment(Uuid $clinicId, Uuid $invoiceId, string $reason): void
    {
        $this->reversePayment->handle($clinicId, $invoiceId, $reason);
    }

    public function grantDiscount(Uuid $clinicId, Uuid $invoiceId, ?int $discountCents, string $reason): void
    {
        $this->grantDiscount->handle($clinicId, $invoiceId, $discountCents, $reason);
    }

    public function cancel(Uuid $clinicId, Uuid $invoiceId, string $reason): void
    {
        $this->cancelInvoice->handle($clinicId, $invoiceId, $reason);
    }

    public function registerFiscalNote(Uuid $clinicId, Uuid $invoiceId, FiscalNoteData $note): void
    {
        $this->registerFiscalNote->handle($clinicId, $invoiceId, $note);
    }

    public function paymentInstructions(): ?string
    {
        return $this->instructions->current()?->text;
    }

    public function updatePaymentInstructions(string $text): void
    {
        $this->updateInstructions->handle($text);
    }

    /** The same rule as InvoiceState::on, for the database. */
    private static function inState(Builder $query, InvoiceState $state, DateTimeImmutable $today): void
    {
        $query->where('status', match ($state) {
            InvoiceState::Paid => InvoiceStatus::Paid->value,
            InvoiceState::Cancelled => InvoiceStatus::Cancelled->value,
            default => InvoiceStatus::Open->value,
        });
        $lastDueInGrace = $today->modify('-'.Invoice::DAYS_OF_GRACE.' days')->format('Y-m-d');

        match ($state) {
            InvoiceState::Open => $query->where('due_on', '>=', $today->format('Y-m-d')),
            InvoiceState::InGrace => $query->where('due_on', '<', $today->format('Y-m-d'))->where('due_on', '>=', $lastDueInGrace),
            InvoiceState::Delinquent => $query->where('due_on', '<', $lastDueInGrace),
            default => $query,
        };
    }

    private function today(DateTimeZone $timeZone): DateTimeImmutable
    {
        return TrialPeriod::day($this->clock->inTimeZone($timeZone)->now());
    }

    private function timeZone(Uuid $clinicId): DateTimeZone
    {
        return $this->directory->find($clinicId)->timeZone ?? new DateTimeZone(Clock::DEFAULT_TIME_ZONE);
    }

    private static function record(stdClass $row, DateTimeImmutable $today): InvoiceRecord
    {
        $dueOn = Timestamp::parse($row->due_on);
        $graceEndsOn = Invoice::lastDayOfGrace($dueOn);

        return new InvoiceRecord(
            new Uuid($row->invoice_id),
            new Uuid($row->clinic_id),
            $row->number,
            InvoiceState::on(InvoiceStatus::from($row->status), $dueOn, $today)->value,
            $row->plan_name,
            $row->plan_version,
            Timestamp::parse($row->period_starts_on),
            Timestamp::parse($row->period_ends_on),
            $row->price_cents,
            $row->discount_cents,
            $row->discount_reason,
            Timestamp::parse($row->issued_on),
            $dueOn,
            $graceEndsOn,
            $today > $graceEndsOn,
            PostgresInvoiceRepository::billedTo($row->billed_to)->toArray(),
            Timestamp::parseNullable($row->paid_on),
            $row->payment_method,
            $row->payment_note,
            Timestamp::parseNullable($row->cancelled_on),
            $row->cancellation_reason,
            $row->fiscal_note_number,
            Timestamp::parseNullable($row->fiscal_note_issued_on),
            $row->fiscal_note_pdf_id !== null,
            $row->fiscal_note_xml_id !== null,
        );
    }
}
