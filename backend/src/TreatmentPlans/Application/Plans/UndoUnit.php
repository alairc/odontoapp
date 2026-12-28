<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;

/**
 * Undoes a unit done, by whoever may edit the plan (RN-PLA-014, RN-PLA-031):
 * the record stays, marked undone, in the plan's history. A plan concluded by
 * itself opens again (T-290).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_EDIT_ANY)]
final readonly class UndoUnit
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private TreatmentPlanRepository $plans,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PlanData
     *
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_APPROVED, EXECUTION_NOT_FOUND or EXECUTION_ALREADY_UNDONE
     */
    public function handle(Actor $actor, Uuid $planId, Uuid $executionId, int $version): array
    {
        return $this->transactions->transactional(function () use ($actor, $planId, $executionId, $version): array {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_EDIT_ANY), $plan);
            $execution = $plan->undoUnit($version, $executionId, $actor->userId, $this->clock->now());
            $this->plans->save($plan);

            $this->audit->record(new AuditEntry('treatment.item_unit_undone', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'item_id' => $execution->itemId->value,
                'execution_id' => $execution->id->value,
                'performed_on' => $execution->performedOn->format('Y-m-d'),
                'plan_status' => $plan->status()->value,
            ]));

            return $this->desk->view($plan, $actor);
        });
    }
}
