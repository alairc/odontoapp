<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\InspectInvitation;

use DateTimeImmutable;

/** What the acceptance screen shows before the person picks a password. */
final readonly class InvitationView
{
    public function __construct(
        public string $name,
        public string $email,
        public string $kind,
        public bool $titular,
        public string $clinicName,
        public DateTimeImmutable $expiresAt,
    ) {}
}
