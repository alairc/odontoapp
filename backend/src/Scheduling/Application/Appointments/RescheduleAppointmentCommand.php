<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Appointments;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

final readonly class RescheduleAppointmentCommand
{
    /**
     * @param  int  $version  the version the user saw (409 when someone saved first)
     * @param  list<string>  $confirmations  the warnings the user saw and accepted (RN-AGE-014, RN-AGE-016)
     */
    public function __construct(
        public Actor $actor,
        public Uuid $appointmentId,
        public int $version,
        public ?string $date,
        public ?string $start,
        public ?string $end,
        public array $confirmations = [],
    ) {}
}
