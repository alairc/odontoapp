<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * When the patients of the current clinic were attended, for the reports
 * (RN-REL-022, RN-REL-023, ADR-0018), read only. Only the status Attended
 * counts (RN-AGE-035); a removed patient is left out (RN-PAC-030).
 *
 * @phpstan-type LastVisit array{patient_id: string, professional_id: string, last_attended_at: DateTimeImmutable}
 * @phpstan-type AttendedLine array{patient_id: string, professional_id: string, appointments: int, last_attended_at: DateTimeImmutable}
 */
interface PatientVisits
{
    /**
     * The patients last attended on the day given (in the clinic) or before,
     * without an active appointment from now on, the most recent first; with a
     * professional, the one of that last appointment (CA-REL-001).
     *
     * @return list<LastVisit>
     */
    public function toReturn(DateTimeImmutable $lastSeenUntil, DateTimeImmutable $now, ?Uuid $professionalId = null): array;

    /**
     * One line per patient and professional attended in the period (midnights
     * in the clinic, both days included), the most recent first.
     *
     * @return list<AttendedLine>
     */
    public function attended(DateTimeImmutable $from, DateTimeImmutable $to, ?Uuid $professionalId = null): array;
}
