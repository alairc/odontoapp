<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Invitation;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The invitation is valid either way; emailed is false when its e-mail did not go out (RN-NOT-006). */
final readonly class SentInvitation
{
    public function __construct(
        public Uuid $invitationId,
        public bool $emailed,
    ) {}
}
