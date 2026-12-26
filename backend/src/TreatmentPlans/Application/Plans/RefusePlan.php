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
 * Records that the patient refused the budget, with an optional reason, by
 * whoever may edit it (RN-PLA-024, RN-PLA-025): it stays in the history.
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_EDIT_ANY)]
final readonly class RefusePlan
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
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT, PLAN_NOT_DRAFT or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $planId, int $version, ?string $reason): array
    {
        return $this->transactions->transactional(function () use ($actor, $planId, $version, $reason): array {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_EDIT_ANY), $plan);
            $plan->assertVersion($version);

            $violations = new Violations;
            $text = $violations->collect('reason', static fn (): ?PlanText => PlanText::reason($reason));
            $violations->throwIfAny();

            $plan->refuse($version, $text, $actor->userId, $this->clock->now());
            $this->plans->save($plan);

            $this->audit->record(new AuditEntry('treatment.plan_refused', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'number' => (string) $plan->number(),
            ]));

            return $this->desk->view($plan, $actor);
        });
    }
}
