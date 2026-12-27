<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\Plans;

/**
 * Where a plan is in its life (PRD-006 §2.3): a draft (budget), refused by
 * the patient, discarded by the clinic, approved (TP-2), and then concluded
 * when every item is done or cancelled (RN-PLA-027), or cancelled with a
 * reason (RN-PLA-040).
 */
enum PlanStatus: string
{
    case Draft = 'draft';
    case Refused = 'refused';
    case Discarded = 'discarded';
    case Approved = 'approved';
    case Concluded = 'concluded';
    case Cancelled = 'cancelled';
}
