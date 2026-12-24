<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\Port;

use DateTimeImmutable;
use OdontoApp\Patients\Application\ListPatients\PatientCursor;
use OdontoApp\Patients\Application\ListPatients\PatientSummary;
use OdontoApp\Patients\Application\ListPatients\SearchTerm;

/** Reads the patients of the current clinic for lists and searches (RLS, ADR-0004). */
interface PatientDirectory
{
    /**
     * Patients not removed (RN-PAC-030) matching the term (all of them when it is empty), the most
     * recently registered first (RN-PAC-022), after the cursor when given.
     *
     * @param  DateTimeImmutable  $today  the clinic's today, for the age
     * @return list<PatientSummary>
     */
    public function find(SearchTerm $term, ?PatientCursor $after, int $limit, DateTimeImmutable $today): array;
}
