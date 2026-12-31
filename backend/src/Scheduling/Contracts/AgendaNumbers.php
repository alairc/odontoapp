<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the agenda counts for the dashboard (RN-REL-001, ADR-0018) and for the
 * use of the account (RN-BKO-021), read only.
 * Only appointments with a patient, commitments left out; those of a removed
 * patient do not count, as they are not on the agenda (RN-AGE-043). With a
 * professional, only their appointments.
 *
 * @phpstan-type ProfessionalDay array{professional_id: string, appointments: int, missed: int}
 */
interface AgendaNumbers
{
    /**
     * The appointments that start on the day (its midnight in the clinic), one
     * line per professional who has any, removed ones included (RN-AGE-047).
     * Cancelled ones do not count; a missed one counts in both numbers
     * (CA-REL-002).
     *
     * @return list<ProfessionalDay>
     */
    public function ofDay(DateTimeImmutable $day, ?Uuid $professionalId = null): array;

    /**
     * How many appointments start in the month of the day given (its midnight in
     * the clinic), past and future, by the same rules of ofDay().
     */
    public function ofMonth(DateTimeImmutable $day): int;

    /**
     * How many active patients were last seen on the day given (in the clinic)
     * or before and have no active appointment from now on (RN-REL-022,
     * CA-REL-001). Only Attended counts as seen (RN-AGE-035); the professional
     * is the one of that last appointment.
     */
    public function patientsToReturn(DateTimeImmutable $lastSeenUntil, DateTimeImmutable $now, ?Uuid $professionalId = null): int;
}
