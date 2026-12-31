<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts;

/** What the use of an account counts of its patients (RN-BKO-021): totals of the current clinic, nothing personal. */
interface PatientNumbers
{
    /** The patients not removed (RN-PAC-030). */
    public function active(): int;
}
