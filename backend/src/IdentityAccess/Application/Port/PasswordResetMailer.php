<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

interface PasswordResetMailer
{
    /** Never fails: the answer must not tell a known e-mail from an unknown one (RN-NOT-006). */
    public function send(PasswordResetLetter $letter): void;
}
