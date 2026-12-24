<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

interface InvitationMailer
{
    public function send(InvitationLetter $letter): void;
}
