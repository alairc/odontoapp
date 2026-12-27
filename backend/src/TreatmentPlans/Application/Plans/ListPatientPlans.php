<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Plans;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\Permissions;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;

/**
 * The plans of a patient, newest number first, with plans.view (RN-PLA-005):
 * drafts and refused budgets; discarded ones are gone (RN-PLA-024).
 *
 * @phpstan-import-type PlanData from PlanView
 */
#[RequiresPermission(Permissions::PLANS_VIEW)]
final readonly class ListPatientPlans
{
    public function __construct(
        private Authorizer $authorizer,
        private PlansDesk $desk,
        private TreatmentPlanRepository $plans,
    ) {}

    /**
     * @return list<PlanData>
     *
     * @throws DomainException FORBIDDEN or PATIENT_NOT_FOUND
     */
    public function handle(Actor $actor, Uuid $patientId): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::PLANS_VIEW));
        $this->desk->assertActivePatient($patientId);

        return $this->desk->list($this->plans->ofPatient($patientId), $actor);
    }
}
