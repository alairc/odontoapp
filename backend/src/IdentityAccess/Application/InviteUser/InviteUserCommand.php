<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\InviteUser;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;

/** A new member of the clinic, invited by a user of the same clinic (RN-IAM-010). */
final readonly class InviteUserCommand
{
    public function __construct(
        /** The authenticated user who invites. */
        public Actor $actor,
        public string $email,
        public string $name,
        public string $kind,
        public ?string $agendaColor = null,
        public ?string $croNumber = null,
        public ?string $croState = null,
    ) {}
}
