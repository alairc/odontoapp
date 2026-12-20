<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Contracts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** An active appointment ahead, as other modules see it: the instants are in UTC; the caller reads them on the clinic's clock. */
final readonly class UpcomingAppointment
{
    public function __construct(
        public Uuid $appointmentId,
        public Uuid $professionalId,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
    ) {}
}
