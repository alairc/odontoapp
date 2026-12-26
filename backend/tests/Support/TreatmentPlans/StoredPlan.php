<?php

declare(strict_types=1);

namespace Tests\Support\TreatmentPlans;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanTerms;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/** A budget stored straight through the repository, without the checks of the use case (saved once: version 1). */
final class StoredPlan
{
    public static function draft(Uuid $clinicId, Uuid $responsibleId, ?Uuid $patientId = null): Uuid
    {
        $clock = app(Clock::class);
        $patient = $patientId ?? AppointmentInput::patient($clinicId);
        $table = CatalogInput::insuranceTable($clinicId, 'Convênio '.bin2hex(random_bytes(3)));

        return InTenant::run($clinicId, static function () use ($clock, $clinicId, $patient, $responsibleId, $table): Uuid {
            $plans = app(TreatmentPlanRepository::class);
            $terms = new PlanTerms($responsibleId, $table, $clock->today(), null, PlanTerms::DEFAULT_VALIDITY_DAYS, null);
            $plan = TreatmentPlan::draft(Uuid::generate($clock), $clinicId, $patient, $plans->nextNumber($clinicId, (int) $clock->now()->format('Y')), $terms, [], $responsibleId, $clock->now());
            $plans->save($plan);

            return $plan->id();
        });
    }
}
