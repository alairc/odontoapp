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
 * Discards a budget, by its responsible or with plans.delete_any (RN-PLA-025,
 * RN-PLA-040): it leaves every list, and its number is not reused (RN-PLA-006).
 */
#[RequiresPermission(Permissions::PLANS_DELETE_ANY)]
final readonly class DiscardPlan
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
     * @throws DomainException PLAN_NOT_FOUND, FORBIDDEN, VERSION_CONFLICT or PLAN_NOT_DRAFT
     */
    public function handle(Actor $actor, Uuid $planId, int $version): void
    {
        $this->transactions->transactional(function () use ($actor, $planId, $version): void {
            $plan = $this->desk->get($planId);
            $this->authorizer->check($actor, new Permission(Permissions::PLANS_DELETE_ANY), $plan);
            $plan->discard($version, $actor->userId, $this->clock->now());
            $this->plans->save($plan);

            $this->audit->record(new AuditEntry('treatment.plan_discarded', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $plan->patientId()->value,
                'number' => (string) $plan->number(),
            ]));
        });
    }
}
