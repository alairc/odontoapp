<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\StartSubscription;

use DateTimeImmutable;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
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
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlanRepository;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;

/**
 * Gives an account its plan (RN-ASS-025): the current version, with 60 days of
 * trial counted from the approval, in the calendar of the clinic (RN-ASS-040).
 * Also for the account that is still "sem plano"; its approval is its registration.
 */
#[RequiresOperator]
final readonly class StartSubscription
{
    public function __construct(
        private ClinicDirectory $directory,
        private SubscriptionPlanRepository $plans,
        private SubscriptionRepository $subscriptions,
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
        $timeZone = ($this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.'))->timeZone;

        $this->tenant->run(
            new Tenant($clinicId, $timeZone),
            fn () => $this->transactions->transactional(function () use ($clinicId, $planId, $approvedAt, $timeZone, $operator): void {
                $subscription = Subscription::start(
                    Uuid::generate($this->clock),
                    $clinicId,
                    $this->plans->get($planId),
                    $approvedAt->setTimezone($timeZone),
                    $this->clock->inTimeZone($timeZone)->now(),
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
