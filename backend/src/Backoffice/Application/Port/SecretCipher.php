<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

use SensitiveParameter;

/**
 * Encrypts the TOTP secret with a key of its own, kept outside the database and
 * apart from the application key (RN-BKO-015).
 */
interface SecretCipher
{
    public function encrypt(#[SensitiveParameter] string $plain): string;

    public function decrypt(string $encrypted): string;
}
