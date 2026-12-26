<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

/**
 * Where a plan is in its life (PRD-006 §2.3): a draft (budget), refused by
 * the patient, discarded by the clinic or approved (TP-2). Conclusion and
 * cancellation come with TP-4.
 */
enum PlanStatus: string
{
    case Draft = 'draft';
    case Refused = 'refused';
    case Discarded = 'discarded';
    case Approved = 'approved';
}
