<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ChangePlan;

use OdontoApp\ClinicalRecords\Contracts\ExamStorage;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\SitePlan;
use OdontoApp\Subscriptions\Contracts\SitePlans;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequest;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequestRepository;
use OdontoApp\Subscriptions\Domain\PlanChange\RequestedPlan;
use OdontoApp\Subscriptions\Domain\Subscription\SubscriptionRepository;

/**
 * The titular asks for one of the plans of the site (RN-ASS-070). Nothing
 * changes until the backoffice confirms; asking again replaces the open request.
 */
#[NoPermissionRequired(reason: 'A prerogative of the titular, not a key of the catalog (RN-ASS-070); checked here.')]
final readonly class RequestPlanChange
{
    public function __construct(
        private SitePlans $plans,
        private SubscriptionRepository $subscriptions,
        private PlanChangeRequestRepository $requests,
        private ExamStorage $examStorage,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return Uuid the request
     *
     * @throws DomainException SUBSCRIPTION_TITULAR_ONLY, VALIDATION_FAILED on plan_id, SUBSCRIPTION_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Actor $actor, string $planId): Uuid
    {
        if (! $actor->titular) {
            throw DomainException::notAllowed('SUBSCRIPTION_TITULAR_ONLY', 'Só o titular da conta pede a troca de plano.');
        }

        $plan = $this->offered($planId);

        return $this->transactions->transactional(function () use ($actor, $plan): Uuid {
            $now = $this->clock->now();
            // Locked first: a decision being made at this moment is seen by the lines below.
            $open = $this->requests->openForUpdate();
            $request = PlanChangeRequest::ask(Uuid::generate($this->clock), $this->subscriptions->get(), $plan, $this->examStorage->usedBytes(), $actor->userId, $now);

            if ($open !== null) {
                $open->replace($now);
                $this->requests->save($open);
            }

            $this->requests->save($request);
            $this->audit->record(new AuditEntry('subscriptions.plan_change_requested', 'subscriptions.plan_change_request', $request->id(), $actor->userId, [
                'plan_id' => $plan->planId->value,
                'plan_version' => $plan->version,
                'replaces' => $open?->id()->value,
            ]));

            return $request->id();
        });
    }

    private function offered(string $planId): RequestedPlan
    {
        $plan = array_find($this->plans->all(), static fn (SitePlan $plan): bool => $plan->planId->value === $planId)
            ?? throw DomainException::businessRule(Violations::DEFAULT_CODE, Violations::DEFAULT_MESSAGE, trim($planId) === ''
                ? new Violation('SUBSCRIPTION_PLAN_REQUIRED', 'Escolha o plano.', 'plan_id')
                : new Violation('SUBSCRIPTION_PLAN_UNAVAILABLE', 'Este plano não está disponível. Escolha outro.', 'plan_id'));

        return new RequestedPlan($plan->planId, $plan->version, $plan->name, Money::fromCents($plan->priceCents), BillingPeriod::from($plan->billingPeriod));
    }
}
