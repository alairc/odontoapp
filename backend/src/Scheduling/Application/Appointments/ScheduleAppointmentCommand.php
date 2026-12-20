<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

final readonly class ScheduleAppointmentCommand
{
    /**
     * @param  list<string>  $confirmations  the warnings the user saw and accepted (RN-AGE-014, RN-AGE-016)
     */
    public function __construct(
        public Actor $actor,
        public Uuid $professionalId,
        public ?string $kind,
        public ?string $date,
        public ?string $start,
        public ?string $end,
        public ?string $patientId = null,
        public ?string $description = null,
        public ?string $note = null,
        public array $confirmations = [],
    ) {}
}
