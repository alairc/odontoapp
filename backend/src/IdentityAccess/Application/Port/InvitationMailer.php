<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

interface InvitationMailer
{
    /** @return bool false when the e-mail did not go out; the invitation stays valid (RN-NOT-006) */
    public function send(InvitationLetter $letter): bool;
}
