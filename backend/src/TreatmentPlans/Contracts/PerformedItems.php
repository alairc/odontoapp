<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The plan items performed in the current clinic (RN-PLA-014), for the report
 * of patients seen (RN-REL-023, ADR-0018), read only.
 *
 * @phpstan-type PerformedItem array{patient_id: string, professional_id: string, plan_id: string, plan_number: string, description: string, units: int}
 */
interface PerformedItems
{
    /**
     * The units performed in the period ("Y-m-d", both ends included) on the
     * given patients and not undone, one line per item and professional who did
     * it, by plan and position; of a plan cancelled later too.
     *
     * @param  list<Uuid>  $patientIds
     * @return list<PerformedItem>
     */
    public function between(string $from, string $to, array $patientIds): array;
}
