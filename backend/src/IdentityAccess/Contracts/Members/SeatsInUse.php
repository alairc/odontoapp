<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Members;

/** The seats a clinic uses of its plan: active users and invitations still valid (RN-ASS-007, RN-ASS-008). */
final readonly class SeatsInUse
{
    /**
     * @param  int  $users  everyone, the Professionals included
     */
    public function __construct(
        public int $professionals,
        public int $users,
    ) {}
}
