<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanNumber;

/** The plans of the current clinic (ADR-0004). A discarded plan is never found again. */
interface TreatmentPlanRepository
{
    /**
     * @throws DomainException PLAN_NOT_FOUND (404), also for a discarded plan or another clinic's
     */
    public function get(Uuid $id): TreatmentPlan;

    /**
     * @throws DomainException VERSION_CONFLICT when someone saved first
     */
    public function save(TreatmentPlan $plan): void;

    /**
     * The plans of a patient that were not discarded, newest number first.
     *
     * @return list<TreatmentPlan>
     */
    public function ofPatient(Uuid $patientId): array;

    /**
     * The next number of the clinic in the year (RN-PLA-006), taken for good:
     * call it inside the transaction that saves the plan.
     */
    public function nextNumber(Uuid $clinicId, int $year): PlanNumber;
}
