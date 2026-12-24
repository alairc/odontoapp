<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\ListPatients;

/** A page of the patient list, with where the next one starts (null on the last page). */
final readonly class PatientPage
{
    /**
     * @param  list<PatientSummary>  $patients
     */
    public function __construct(
        public array $patients,
        public ?PatientCursor $next,
    ) {}
}
