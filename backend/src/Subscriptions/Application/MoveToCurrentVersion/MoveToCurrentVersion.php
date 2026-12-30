<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\MoveToCurrentVersion;

use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\IssueInvoices\BilledAccount;
use OdontoApp\Subscriptions\Application\Port\InvoiceMailer;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;

/**
 * Moves an account to the current version of its plan (RN-ASS-005). The titular
 * is told by e-mail, and the new price waits 30 days.
 */
#[RequiresOperator]
final readonly class MoveToCurrentVersion
{
    public function __construct(
        private ClinicAccounts $accounts,
        private AccountMembers $members,
        private SubscriptionRepository $subscriptions,
        private SubscriptionPlanRepository $plans,
        private InvoiceMailer $mailer,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, CLINIC_NOT_FOUND, SUBSCRIPTION_NOT_FOUND or SUBSCRIPTION_ALREADY_CURRENT
     */
    public function handle(Uuid $clinicId): void
    {
        $operator = $this->operators->operatorId();
        $account = BilledAccount::find($clinicId, $this->accounts, $this->members);

        $this->tenant->run($account->tenant, fn () => $this->transactions->transactional(function () use ($account, $operator): void {
            $subscription = $this->subscriptions->getForUpdate();
            $plan = $this->plans->get($subscription->planId());
            $from = $subscription->planVersion();
            $newPriceFrom = $subscription->moveToCurrentVersion($plan, $this->clock->inTimeZone($account->tenant->timeZone)->now());
            $this->subscriptions->save($subscription);
            $this->mailer->planVersionChanged($subscription, $plan->name()->value, $plan->current(), $newPriceFrom, $account->contact);

            $this->audit->record(new AuditEntry('subscriptions.version_changed', 'subscriptions.subscription', $subscription->id(), $operator, [
                'from' => $from,
                'to' => $subscription->planVersion(),
                'new_price_from' => $newPriceFrom->format('Y-m-d'),
            ]));
        }));
    }
}
