<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\StartSubscription;

use DateTimeImmutable;
use DateTimeZone;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Authorization\RequiresOperator;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\Port\TrialDocuments;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;

/**
 * Gives an account its plan (RN-ASS-025): the current version, with 60 days of
 * trial counted from the approval, in the calendar of the clinic (RN-ASS-040),
 * or none when its document already had one (RN-ASS-041).
 * Also for the account that is still "sem plano"; its approval is its registration.
 */
#[RequiresOperator]
final readonly class StartSubscription
{
    public function __construct(
        private ClinicAccounts $accounts,
        private SubscriptionPlanRepository $plans,
        private SubscriptionRepository $subscriptions,
        private TrialDocuments $trials,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, CLINIC_NOT_FOUND, SUBSCRIPTION_PLAN_NOT_FOUND,
     *                         SUBSCRIPTION_PLAN_UNAVAILABLE or SUBSCRIPTION_ALREADY_EXISTS
     */
    public function handle(Uuid $clinicId, Uuid $planId, DateTimeImmutable $approvedAt): void
    {
        $operator = $this->operators->operatorId();
        $account = $this->accounts->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');
        $timeZone = new DateTimeZone($account->profile->timeZone ?? Clock::DEFAULT_TIME_ZONE);
        $document = $account->contractor->document;

        $this->tenant->run(
            new Tenant($clinicId, $timeZone),
            fn () => $this->transactions->transactional(function () use ($clinicId, $planId, $approvedAt, $timeZone, $document, $operator): void {
                $subscription = Subscription::start(
                    Uuid::generate($this->clock),
                    $clinicId,
                    $this->plans->get($planId),
                    $approvedAt->setTimezone($timeZone),
                    $this->clock->inTimeZone($timeZone)->now(),
                    $document,
                    $this->trials->hadTrial($document),
                );
                $this->subscriptions->save($subscription);

                $this->audit->record(new AuditEntry('subscriptions.subscription_started', 'subscriptions.subscription', $subscription->id(), $operator, [
                    'plan_id' => $planId->value,
                    'plan_version' => $subscription->planVersion(),
                    'trial_ends_on' => $subscription->trial()->endsOn->format('Y-m-d'),
                ]));
            }),
        );
    }
}
