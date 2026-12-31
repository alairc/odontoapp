<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\IssueInvoices;

use DateTimeImmutable;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\BillingGateway;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Domain\Account\SuspensionRepository;
use OdontoApp\Subscriptions\Domain\Invoice\Invoice;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceRepository;
use OdontoApp\Subscriptions\Domain\Plan\PlanVersion;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;
use OdontoApp\Subscriptions\Domain\ValueObject\BillingCycle;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;

/**
 * Issues the invoices an account is due today, in its time zone (RN-ASS-050),
 * and e-mails each one (RN-ASS-052). Running again issues nothing: the row of
 * the subscription is locked and each cycle starts once (RN-ASS-056). A cycle
 * that starts with the account delinquent or suspended, or on a free plan (RN-ASS-002), passes
 * without an invoice.
 */
#[NoPermissionRequired(reason: 'Run only by the daily routine, with no user (RN-ASS-050).')]
final readonly class IssueAccountInvoices
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountMembers $members,
        private SubscriptionRepository $subscriptions,
        private SubscriptionPlanRepository $plans,
        private InvoiceRepository $invoices,
        private SuspensionRepository $suspensions,
        private BillingGateway $gateway,
        private InvoiceMailer $mailer,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    /**
     * @return int how many invoices were issued
     *
     * @throws DomainException CLINIC_NOT_FOUND or SUBSCRIPTION_NOT_FOUND
     */
    public function handle(Uuid $clinicId): int
    {
        $account = BilledAccount::find($clinicId, $this->accounts, $this->members);

        return $this->tenant->run($account->tenant, fn (): int => $this->transactions->transactional(function () use ($account): int {
            $now = $this->clock->inTimeZone($account->tenant->timeZone)->now();
            $today = TrialPeriod::day($now);
            $subscription = $this->subscriptions->getForUpdate();
            $issued = 0;

            while ($subscription->hasCycleToStartOn($today)) {
                $version = $this->plans->version($subscription->planId(), $subscription->versionBilledOn($subscription->nextCycleOn()));
                $cycle = $subscription->nextCycle($version->terms->period);

                if (! $version->terms->price->isZero() && ! $this->blockedOn($cycle->startsOn)) {
                    $this->issue($subscription, $version, $cycle, $today, $account);
                    $issued++;
                }

                $subscription->startCycle($cycle, $version->number, $now);
            }

            $this->subscriptions->save($subscription);

            return $issued;
        }));
    }

    private function blockedOn(DateTimeImmutable $day): bool
    {
        return $this->suspensions->coversDay($day) || array_any($this->invoices->all(), static fn (Invoice $invoice): bool => $invoice->blocksOn($day));
    }

    private function issue(Subscription $subscription, PlanVersion $version, BillingCycle $cycle, DateTimeImmutable $today, BilledAccount $account): void
    {
        $invoice = Invoice::issue(
            Uuid::generate($this->clock),
            $subscription->clinicId(),
            $subscription->id(),
            $this->invoices->nextNumber(),
            $subscription->planId(),
            $this->plans->get($subscription->planId())->name()->value,
            $version->number,
            $version->terms->price,
            $cycle,
            $today,
            $account->party,
        );
        $this->invoices->save($invoice);
        $this->mailer->invoiceIssued($invoice, $account->contact, $this->gateway->charge($invoice));

        $this->audit->record(new AuditEntry('subscriptions.invoice_issued', 'subscriptions.invoice', $invoice->id(), null, [
            'number' => $invoice->number(),
            'period_starts_on' => $cycle->startsOn->format('Y-m-d'),
            'amount_cents' => $invoice->amount()->cents,
        ]));
    }
}
