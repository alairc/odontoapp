<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the current clinic gave back on cancelled plans (RN-PLA-041), for the
 * dashboard and the report of payments (RN-REL-004, RN-REL-024, ADR-0018),
 * read only.
 */
interface PlanRefunds
{
    /**
     * The sum in cents, by the day of the refund ("Y-m-d" in the clinic, both
     * ends included), of every patient, removed ones too; with a responsible,
     * only of the plans they answer for (RN-REL-003); with a method (RN-FIN-005),
     * only what was given back by it.
     */
    public function refundedCents(string $from, string $to, ?Uuid $responsibleId = null, ?string $method = null): int;
}
