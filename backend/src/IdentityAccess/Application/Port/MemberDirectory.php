<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\IdentityAccess\Application\ListUsers\MemberView;
use OdontoApp\IdentityAccess\Application\ListUsers\PendingInvitationView;

/** Reads the users and the open invitations of the current tenant, for the users screen. */
interface MemberDirectory
{
    /** @return list<MemberView> the titular first, then by name; removed users included */
    public function members(): array;

    /** @return list<PendingInvitationView> invitations of members neither accepted nor canceled, newest first */
    public function pendingInvitations(): array;
}
