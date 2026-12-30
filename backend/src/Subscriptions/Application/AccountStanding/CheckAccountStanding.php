<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\AccountStanding;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\IssueInvoices\BilledAccount;
use OdontoApp\Subscriptions\Application\Port\AccountStandings;
use OdontoApp\Subscriptions\Application\Port\BillingContact;
use OdontoApp\Subscriptions\Application\Port\BillingGateway;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Domain\Account\AccountStanding;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceRepository;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceState;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;

/**
 * Tells the titular what the calendar brought today: the trial about to end
 * (RN-ASS-042), an invoice in grace (RN-ASS-060) and the block (RN-ASS-061).
 * Each notice goes out once, so running again sends nothing. A suspended
 * account receives none.
 */
#[NoPermissionRequired(reason: 'Run only by the routine, with no user (RN-ASS-061).')]
final readonly class CheckAccountStanding
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountMembers $members,
        private AccountStandings $standings,
        private SubscriptionRepository $subscriptions,
        private SubscriptionPlanRepository $plans,
        private InvoiceRepository $invoices,
        private DelinquencyAnnouncer $announcer,
        private BillingGateway $gateway,
        private InvoiceMailer $mailer,
        private TransactionManager $transactions,
        private TenantContext $tenant,
    ) {}

    /**
     * @throws DomainException CLINIC_NOT_FOUND or SUBSCRIPTION_NOT_FOUND
     */
    public function handle(Uuid $clinicId): void
    {
        $account = BilledAccount::find($clinicId, $this->accounts, $this->members);

        $this->tenant->run($account->tenant, fn () => $this->transactions->transactional(function () use ($account): void {
            $standing = $this->standings->current();

            if ($standing->suspended) {
                return;
            }

            $this->warnOfTrialEnd($standing, $account->contact);
            $this->warnOfGrace($standing, $account->contact);
            $this->announcer->announce($account->contact);
        }));
    }

    private function warnOfTrialEnd(AccountStanding $standing, BillingContact $contact): void
    {
        $daysLeft = $standing->trialDaysLeft();
        $notice = $daysLeft === null ? null : TrialPeriod::noticeFor($daysLeft);

        if ($notice === null) {
            return;
        }

        $subscription = $this->subscriptions->get();
        $version = $this->plans->version($subscription->planId(), $subscription->versionBilledOn($subscription->firstCycleOn()));

        // A free plan has no invoice (RN-ASS-002): nothing changes when the trial ends.
        if (! $version->terms->price->isZero()) {
            $this->mailer->trialEnding($subscription, $notice, $this->plans->get($subscription->planId())->name()->value, $version, $contact);
        }
    }

    private function warnOfGrace(AccountStanding $standing, BillingContact $contact): void
    {
        foreach ($this->invoices->all() as $invoice) {
            if (InvoiceState::on($invoice->status(), $invoice->dueOn(), $standing->today) === InvoiceState::InGrace) {
                $this->mailer->invoiceOverdue($invoice, $contact, $this->gateway->howToPay());
            }
        }
    }
}
