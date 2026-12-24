<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Which invitation, of which clinic, a token hash points to (ADR-0004 §5). */
final readonly class InvitationLocation
{
    public function __construct(
        public Uuid $invitationId,
        public Uuid $clinicId,
    ) {}
}
