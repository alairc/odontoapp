<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use SensitiveParameter;

interface OperatorPasswordHasher
{
    public function hash(#[SensitiveParameter] string $password): OperatorPasswordHash;

    /**
     * Without a hash (unknown e-mail) it still spends the time of a real check
     * and answers false, so the answer time does not tell which e-mails exist.
     */
    public function verify(#[SensitiveParameter] string $password, ?OperatorPasswordHash $hash): bool;
}
