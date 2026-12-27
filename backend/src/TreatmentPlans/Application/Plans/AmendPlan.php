<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Messaging\EventPublisher;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\TreatmentPlanAmended;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;

/**
 * Amends the items of an approved plan, by whoever may edit it (RN-PLA-030,
 * RN-PLA-031, RN-PLA-033): the new value goes out in
 * treatment_plans.plan_amended.v1 through the outbox, in the same
 * transaction (rule 6), and the financial module changes only the
 * installments not paid (CA-PLA-002, CA-PLA-008).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_EDIT_ANY)]
final readonly class AmendPlan
{
    public function __construct(
        private Authorizer $authorizer,
        private PlanAmender $amender,
        private PlansDesk $desk,
        private TreatmentPlanRepository $plans,
        private TransactionManager $transactions,
        private EventPublisher $events,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PlanData
     *
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_APPROVED, PLAN_ACCOUNT_PENDING,
     *                         PLAN_ITEMS_LIMIT, DISCOUNT_EXCEEDS_SUBTOTAL or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $planId, AmendmentInput $input): array
    {
        return $this->transactions->transactional(function () use ($actor, $planId, $input): array {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_EDIT_ANY), $plan);
            $amended = $this->amender->amend($actor, $plan, $input);
            $before = $amended['previous_items'];
            $plan = $amended['plan'];
            $this->plans->save($plan);

            $now = $this->clock->now();
            $needsInstallment = count($amended['installments']['after']) > count($amended['installments']['before']);
            $this->events->publish(new TreatmentPlanAmended(
                Uuid::generate($this->clock),
                $now,
                $plan->id(),
                $plan->patientId(),
                (string) $plan->number(),
                $amended['previous_total_cents'],
                $plan->total()->cents,
                $this->clock->today()->format('Y-m-d'),
                $actor->userId,
                $needsInstallment ? $input->newInstallmentDueDate : null,
                $needsInstallment ? $input->newInstallmentPaymentMethod : null,
            ));

            $known = array_map(static fn (PlanItem $item): string => $item->id->value, $before);
            $this->audit->record(new AuditEntry('treatment.plan_amended', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'number' => (string) $plan->number(),
                'previous_total_cents' => $amended['previous_total_cents'],
                'total_cents' => $plan->total()->cents,
                'items_added' => count(array_filter($plan->items(), static fn (PlanItem $item): bool => ! in_array($item->id->value, $known, true))),
                'items_cancelled' => count(array_filter($plan->items(), static fn (PlanItem $item): bool => $item->isCancelled())) - count(array_filter($before, static fn (PlanItem $item): bool => $item->isCancelled())),
            ]));

            return $this->desk->view($plan, $actor);
        });
    }
}
