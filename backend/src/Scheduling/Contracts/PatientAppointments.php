<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The appointments of a patient, for other modules (rule 1): a patient with
 * active appointments ahead cannot be removed (RN-PAC-031, T-157).
 */
interface PatientAppointments
{
    /**
     * The active appointments of the patient of the current clinic that start
     * at `from` or later, by start.
     *
     * @return list<UpcomingAppointment>
     */
    public function upcoming(Uuid $patientId, DateTimeImmutable $from): array;
}
