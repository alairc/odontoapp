<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

interface PasswordResetMailer
{
    public function send(PasswordResetLetter $letter): void;
}
