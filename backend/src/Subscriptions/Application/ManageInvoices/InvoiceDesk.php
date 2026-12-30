<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ManageInvoices;

use DateTimeImmutable;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\AccountStanding\DelinquencyAnnouncer;
use OdontoApp\Subscriptions\Application\IssueInvoices\BilledAccount;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceRepository;

/**
 * The way every change of an operator on an invoice goes: in the tenant, with
 * the row locked, and audited. A change that blocks or frees the account is told
 * at once (RN-ASS-054, RN-ASS-065).
 */
final readonly class InvoiceDesk
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountMembers $members,
        private InvoiceRepository $invoices,
        private DelinquencyAnnouncer $announcer,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    /**
     * @param  callable(Invoice, DateTimeImmutable): array<string, scalar|null>  $change  takes the invoice and now in
     *                                                                                    the time zone of the clinic; returns the metadata of the audit
     *
     * @throws DomainException CLINIC_NOT_FOUND, INVOICE_NOT_FOUND or the ones of the change
     */
    public function change(Uuid $clinicId, Uuid $invoiceId, Uuid $operator, string $action, callable $change): void
    {
        $account = BilledAccount::find($clinicId, $this->accounts, $this->members);

        $this->tenant->run(
            $account->tenant,
            fn () => $this->transactions->transactional(function () use ($invoiceId, $operator, $action, $change, $account): void {
                $invoice = $this->invoices->getForUpdate($invoiceId);
                $metadata = $change($invoice, $this->clock->inTimeZone($account->tenant->timeZone)->now());
                $this->invoices->save($invoice);

                $this->audit->record(new AuditEntry("subscriptions.{$action}", 'subscriptions.invoice', $invoice->id(), $operator, ['number' => $invoice->number(), ...$metadata]));
                $this->announcer->announce($account->contact);
            }),
        );
    }

    /**
     * A day typed by the operator, midnight UTC.
     *
     * @throws DomainException with the code given
     */
    public static function day(string $value, string $code, string $message): DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

        return $day !== false && $day->format('Y-m-d') === $value ? $day : throw DomainException::businessRule($code, $message);
    }
}
