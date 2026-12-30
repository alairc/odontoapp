<?php

declare(strict_types=1);

namespace Tests\Support\Subscriptions;

use Illuminate\Support\Facades\Artisan;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalFileData;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalNoteData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePaymentData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;

/** The invoices of the tests: issued by the real routine, changed as an operator would. */
final class InvoiceInput
{
    public const string PDF = "%PDF-1.7\nnota ficticia";

    public const string XML = '<?xml version="1.0" encoding="UTF-8"?><Nfse><Numero>2027001</Numero></Nfse>';

    /** Runs the routine; returns what it said. */
    public static function issueDue(): string
    {
        Artisan::call('subscriptions:issue-invoices');

        return trim(Artisan::output());
    }

    /**
     * Runs work on the invoices as an operator with a recent second factor, on the backoffice role.
     *
     * @template T
     *
     * @param  callable(AccountInvoices): T  $work
     * @return T
     */
    public static function manage(callable $work): mixed
    {
        return AsOperator::run(static fn (): mixed => OnBackofficeRole::run(static fn (): mixed => $work(app(AccountInvoices::class))));
    }

    /** @return list<InvoiceRecord> the invoices of the account, the oldest first, in the states of its own calendar */
    public static function of(Uuid $clinicId): array
    {
        return self::manage(static fn (AccountInvoices $invoices): array => array_map(
            static fn (InvoiceRecord $invoice): InvoiceRecord => $invoices->find($invoice->invoiceId) ?? $invoice,
            array_reverse($invoices->search($clinicId, null, 1, 100)->invoices),
        ));
    }

    public static function last(Uuid $clinicId): InvoiceRecord
    {
        $invoices = self::of($clinicId);

        return $invoices[count($invoices) - 1] ?? throw new \RuntimeException('No invoice.');
    }

    /** The clinic hires a plan whose first cycle is today, and is billed. */
    public static function billedToday(Uuid $clinicId): InvoiceRecord
    {
        // A probe calls the fixtures of many routes on one clinic: it is billed once.
        if (self::of($clinicId) !== []) {
            return self::last($clinicId);
        }

        $approved = app(Clock::class)->now()->modify('-61 days');
        $plan = PlanInput::create(['maxProfessionals' => null, 'maxUsers' => null]);
        AsOperator::run(static fn () => OnBackofficeRole::run(static fn () => app(AccountSubscriptions::class)->start($clinicId, $plan, $approved)));
        self::issueDue();

        return self::last($clinicId);
    }

    public static function pay(InvoiceRecord $invoice, string $paidOn): void
    {
        self::manage(static fn (AccountInvoices $invoices) => $invoices->recordPayment($invoice->clinicId, $invoice->invoiceId, new InvoicePaymentData($paidOn, 'pix', $invoice->amountCents())));
    }

    public static function file(string $bytes): FiscalFileData
    {
        $stream = fopen('php://memory', 'r+b');
        fwrite($stream, $bytes);
        rewind($stream);

        return new FiscalFileData($stream, strlen($bytes));
    }

    /** Records a fiscal note with both files on the invoice. */
    public static function withFiscalNote(InvoiceRecord $invoice, string $issuedOn): void
    {
        self::manage(static fn (AccountInvoices $invoices) => $invoices->registerFiscalNote($invoice->clinicId, $invoice->invoiceId, new FiscalNoteData('2027001', $issuedOn, self::file(self::PDF), self::file(self::XML))));
    }
}
