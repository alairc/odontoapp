<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Authorization;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Who runs a use case (ADR-0015 §2): the user, their clinic, whether they are a
 * Professional and whether they are the titular. Built by CurrentActor from the
 * session; a job or command builds it from the user it acts for.
 */
final readonly class Actor
{
    public function __construct(
        public Uuid $userId,
        public Uuid $clinicId,
        public bool $professional,
        public bool $titular,
    ) {}
}
