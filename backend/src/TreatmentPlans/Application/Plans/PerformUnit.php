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
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\ItemExecution;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;

/**
 * Marks one unit of an item of an approved plan as done, by whoever may edit
 * the plan (RN-PLA-014, RN-PLA-031): the date, today by default and never in
 * the future, and the Professional, the user by default. The last unit of
 * the last pending item concludes the plan (RN-PLA-027).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_EDIT_ANY)]
final readonly class PerformUnit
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
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_APPROVED, PLAN_ITEM_NOT_FOUND,
     *                         ITEM_CANCELLED, ITEM_ALREADY_DONE or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $planId, Uuid $itemId, int $version, ?string $performedOn, ?string $professionalId): array
    {
        return $this->transactions->transactional(function () use ($actor, $planId, $itemId, $version, $performedOn, $professionalId): array {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_EDIT_ANY), $plan);
            $plan->assertVersion($version);
            $plan->assertUnderway();
            $plan->item($itemId);

            $today = $this->clock->today();
            $violations = new Violations;
            $day = $this->desk->day($performedOn, 'performed_on', $violations) ?? $today;
            $violations->collectAll(static fn () => TreatmentPlan::checkPerformedOn($day, $today));
            $professional = $this->desk->professional($actor, $professionalId, $violations);
            $violations->throwIfAny();

            /** @var Uuid $professional */
            $execution = new ItemExecution(Uuid::generate($this->clock), $itemId, $day, $professional, $actor->userId, $this->clock->now());
            $plan->performUnit($version, $execution, $today);
            $this->plans->save($plan);

            $this->audit->record(new AuditEntry('treatment.item_unit_done', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'item_id' => $itemId->value,
                'execution_id' => $execution->id->value,
                'performed_on' => $day->format('Y-m-d'),
                'professional_id' => $professional->value,
                'plan_status' => $plan->status()->value,
            ]));

            return $this->desk->view($plan, $actor);
        });
    }
}
