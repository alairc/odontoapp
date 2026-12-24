<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain\ValueObject;

use DateTimeImmutable;
use OdontoApp\Scheduling\Domain\AppointmentStatus;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** One line of the status history of an appointment: who changed it, when, and why (RN-AGE-034, RN-AGE-036). */
final readonly class StatusChange
{
    public function __construct(
        public AppointmentStatus $from,
        public AppointmentStatus $to,
        public Uuid $changedBy,
        public DateTimeImmutable $changedAt,
        public ?FreeText $reason,
    ) {}
}
