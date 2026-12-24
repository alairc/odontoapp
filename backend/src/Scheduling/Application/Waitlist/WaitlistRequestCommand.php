<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Waitlist;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;

final readonly class WaitlistRequestCommand
{
    /**
     * @param  array{weekdays?: mixed, shift?: string|null, until?: string|null, note?: string|null}  $preferences
     */
    public function __construct(
        public Actor $actor,
        public ?string $patientId,
        public ?string $professionalId,
        public array $preferences,
    ) {}
}
