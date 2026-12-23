<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The appointment an evolution came from (RN-PRO-006): its ID in Scheduling
 * and when it started, kept as it was when the evolution was recorded.
 */
final readonly class AppointmentLink
{
    public function __construct(
        public Uuid $appointmentId,
        public DateTimeImmutable $startsAt,
    ) {}
}
