<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;

/**
 * Creates a budget for an active patient, with plans.create (RN-PLA-001,
 * RN-PLA-002, RN-PLA-020): it takes the next number of the clinic in the year,
 * in the clinic's time zone (RN-PLA-006).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_CREATE)]
final readonly class CreatePlan
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private TreatmentPlanRepository $plans,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PlanData
     *
     * @throws DomainException FORBIDDEN, PATIENT_NOT_FOUND or VALIDATION_FAILED with every broken field
     */
    public function handle(Actor $actor, Uuid $patientId, PlanInput $input): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::PLANS_CREATE));
        $this->desk->assertActivePatient($patientId);
        [$terms, $items] = $this->desk->read($actor, $input, null);

        return $this->transactions->transactional(function () use ($actor, $patientId, $terms, $items): array {
            $clinicId = $this->tenant->clinicId();
            $now = $this->clock->now();
            $number = $this->plans->nextNumber($clinicId, (int) $now->format('Y'));
            $plan = TreatmentPlan::draft(Uuid::generate($this->clock), $clinicId, $patientId, $number, $terms, $items, $actor->userId, $now);
            $this->plans->save($plan);

            $this->audit->record(new AuditEntry('treatment.plan_created', 'treatment.plan', $plan->id(), $actor->userId, [
                'patient_id' => $patientId->value,
                'number' => (string) $number,
                'responsible_id' => $terms->responsibleId->value,
            ]));

            return $this->desk->view($plan, $actor);
        });
    }
}
