<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ChangePlan;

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
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequestRepository;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;

/**
 * Confirms the plan the titular asked for (RN-ASS-070): the limits change now,
 * the price in the next invoice (RN-ASS-071). A smaller limit than the use is
 * allowed (RN-ASS-011).
 */
#[RequiresOperator]
final readonly class ConfirmPlanChange
{
    public function __construct(
        private ClinicDirectory $directory,
        private PlanChangeRequestRepository $requests,
        private SubscriptionRepository $subscriptions,
        private SubscriptionPlanRepository $plans,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException OPERATOR_REQUIRED, CLINIC_NOT_FOUND, PLAN_CHANGE_NOT_FOUND, PLAN_CHANGE_NOT_OPEN or SUBSCRIPTION_PLAN_UNAVAILABLE
     */
    public function handle(Uuid $clinicId, Uuid $requestId): void
    {
        $operator = $this->operators->operatorId();
        $clinic = $this->directory->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        $this->tenant->run(new Tenant($clinicId, $clinic->timeZone), fn () => $this->transactions->transactional(function () use ($requestId, $operator): void {
            $now = $this->clock->now();
            $request = $this->requests->getForUpdate($requestId);
            $request->confirm($now);
            $subscription = $this->subscriptions->getForUpdate();
            $from = ['from_plan_id' => $subscription->planId()->value, 'from_version' => $subscription->planVersion()];
            $subscription->changePlan($this->plans->get($request->plan()->planId), $request->plan()->version, $now);
            $this->subscriptions->save($subscription);
            $this->requests->save($request);
            $this->audit->record(new AuditEntry('subscriptions.plan_changed', 'subscriptions.subscription', $subscription->id(), $operator, [
                ...$from,
                'to_plan_id' => $subscription->planId()->value,
                'to_version' => $subscription->planVersion(),
                'request_id' => $request->id()->value,
            ]));
        }));
    }
}
