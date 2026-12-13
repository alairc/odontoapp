<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\CurrentUser;

/** The logged-in user and their clinic, as the application shell shows them. */
final readonly class CurrentUserView
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public string $kind,
        public bool $titular,
        public ?string $agendaColor,
        public ?string $croNumber,
        public ?string $croState,
        public string $clinicId,
        public string $clinicName,
        public string $timeZone,
    ) {}
}
