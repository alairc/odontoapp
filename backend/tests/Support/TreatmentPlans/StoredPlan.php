<?php

declare(strict_types=1);

namespace Tests\Support\TreatmentPlans;

use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\Plans\ItemExecution;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanTerms;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanApproval;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Quantity;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;
use OdontoApp\TreatmentPlans\Domain\ValueObject\UnitPrice;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/** A budget stored straight through the repository, without the checks of the use case (saved once: version 1). */
final class StoredPlan
{
    public static function draft(Uuid $clinicId, Uuid $responsibleId, ?Uuid $patientId = null, bool $withItem = false): Uuid
    {
        $clock = app(Clock::class);
        $patient = $patientId ?? AppointmentInput::patient($clinicId);
        $table = CatalogInput::insuranceTable($clinicId, 'Convênio '.bin2hex(random_bytes(3)));

        return InTenant::run($clinicId, static function () use ($clock, $clinicId, $patient, $responsibleId, $table, $withItem): Uuid {
            $plans = app(TreatmentPlanRepository::class);
            $terms = new PlanTerms($responsibleId, $table, $clock->today(), null, PlanTerms::DEFAULT_VALIDITY_DAYS, null);
            $plan = TreatmentPlan::draft(Uuid::generate($clock), $clinicId, $patient, $plans->nextNumber($clinicId, (int) $clock->now()->format('Y')), $terms, $withItem ? [self::item()] : [], $responsibleId, $clock->now());
            $plans->save($plan);

            return $plan->id();
        });
    }

    /** A budget with one item of R$ 300,00, ready to be approved (RN-PLA-004). */
    public static function approvable(Uuid $clinicId, Uuid $responsibleId, ?Uuid $patientId = null): Uuid
    {
        return self::draft($clinicId, $responsibleId, $patientId, true);
    }

    /**
     * The approvable budget approved in 1 installment by PIX (version 2),
     * without the event: no account in Receivables. With a unit done, the
     * plan is at version 3.
     */
    public static function approved(Uuid $clinicId, Uuid $responsibleId, bool $withUnitDone = false): Uuid
    {
        $id = self::approvable($clinicId, $responsibleId);
        $clock = app(Clock::class);

        InTenant::run($clinicId, static function () use ($clock, $id, $responsibleId, $withUnitDone): void {
            $plans = app(TreatmentPlanRepository::class);
            $plan = $plans->get($id);
            $plan->approve(1, new PlanApproval($responsibleId, $clock->now(), 'pix', 1, false));
            $plans->save($plan);

            if ($withUnitDone) {
                $plan->performUnit(2, new ItemExecution(Uuid::generate($clock), $plan->items()[0]->id, $clock->today(), $responsibleId, $responsibleId, $clock->now()), $clock->today());
                $plans->save($plan);
            }
        });

        return $id;
    }

    public static function find(Uuid $clinicId, Uuid $planId): TreatmentPlan
    {
        return InTenant::run($clinicId, static fn (): TreatmentPlan => app(TreatmentPlanRepository::class)->get($planId));
    }

    private static function item(): PlanItem
    {
        $clock = app(Clock::class);

        return new PlanItem(Uuid::generate($clock), Uuid::generate($clock), PlanText::description('Restauração em resina'), new UnitPrice(30000), new Quantity(1), ToothSelection::of([], null, []));
    }
}
