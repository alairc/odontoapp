<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowInvoices;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Subscriptions\Application\Port\ClinicInvoice;
use OdontoApp\Subscriptions\Application\Port\ClinicInvoices;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceState;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;

/**
 * The invoices of the clinic with their fiscal notes, for the titular and who
 * has reports.financial (RN-ASS-057, RN-ASS-062, RN-ASS-063).
 *
 * @phpstan-type InvoiceData array{invoice_id: string, number: int, plan_name: string, period_starts_on: string, period_ends_on: string, amount_cents: int, issued_on: string, due_on: string, state: string, days_overdue: int, paid_on: string|null, fiscal_note: array{number: string, issued_on: string, files: list<string>}|null}
 */
#[RequiresPermission(Permissions::REPORTS_FINANCIAL)]
final readonly class ListInvoices
{
    public function __construct(
        private Authorizer $authorizer,
        private ClinicInvoices $invoices,
        private Clock $clock,
    ) {}

    /**
     * @return list<InvoiceData> the newest first
     *
     * @throws DomainException FORBIDDEN
     */
    public function handle(Actor $actor): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL));
        $today = TrialPeriod::day($this->clock->today());

        return array_map(static function (ClinicInvoice $invoice) use ($today): array {
            $state = InvoiceState::on($invoice->status, $invoice->dueOn, $today);
            $overdue = $state === InvoiceState::InGrace || $state === InvoiceState::Delinquent;

            return [
                'invoice_id' => $invoice->invoiceId,
                'number' => $invoice->number,
                'plan_name' => $invoice->planName,
                'period_starts_on' => $invoice->periodStartsOn->format('Y-m-d'),
                'period_ends_on' => $invoice->periodEndsOn->format('Y-m-d'),
                'amount_cents' => $invoice->amountCents,
                'issued_on' => $invoice->issuedOn->format('Y-m-d'),
                'due_on' => $invoice->dueOn->format('Y-m-d'),
                'state' => $state->value,
                'days_overdue' => $overdue ? (int) $invoice->dueOn->diff($today)->days : 0,
                'paid_on' => $invoice->paidOn?->format('Y-m-d'),
                'fiscal_note' => $invoice->fiscalNoteNumber === null || $invoice->fiscalNoteIssuedOn === null ? null : [
                    'number' => $invoice->fiscalNoteNumber,
                    'issued_on' => $invoice->fiscalNoteIssuedOn->format('Y-m-d'),
                    'files' => $invoice->fiscalFiles,
                ],
            ];
        }, $this->invoices->all());
    }
}
