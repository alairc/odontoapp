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
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;

/**
 * "Encerrar tratamento" (RN-PLA-027), with a reason, by the responsible or
 * with plans.edit_any: the pending items are cancelled and the plan is
 * concluded; the value and the installments stay as they are (RN-PLA-023).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_EDIT_ANY)]
final readonly class CloseTreatment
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
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_APPROVED, PLAN_ALREADY_CONCLUDED or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $planId, int $version, ?string $reason): array
    {
        return $this->transactions->transactional(function () use ($actor, $planId, $version, $reason): array {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_EDIT_ANY), $plan);
            $plan->assertVersion($version);
            $plan->assertUnderway();

            $violations = new Violations;
            $text = $violations->collect('reason', static fn (): PlanText => PlanText::requiredReason($reason));
            $violations->throwIfAny();

            /** @var PlanText $text */
            $plan->closeTreatment($version, $text, $actor->userId, $this->clock->now());
            $this->plans->save($plan);

            $this->audit->record(new AuditEntry('treatment.plan_closed', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'number' => (string) $plan->number(),
                'reason' => $text->value,
            ]));

            return $this->desk->view($plan, $actor);
        });
    }
}
