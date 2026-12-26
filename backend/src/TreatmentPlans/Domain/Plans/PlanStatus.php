<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

/**
 * Where a plan is in its life (PRD-006 §2.3). TP-1 has the budget only: a
 * draft, refused by the patient or discarded by the clinic. Approval,
 * conclusion and cancellation come with the next deliveries.
 */
enum PlanStatus: string
{
    case Draft = 'draft';
    case Refused = 'refused';
    case Discarded = 'discarded';
}
