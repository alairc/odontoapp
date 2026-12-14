<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Accounts;

/**
 * The titular of an account as typed in the backoffice (RN-BKO-020): kind
 * "professional" (with agenda colour and, optionally, CRO) or "collaborator".
 */
final readonly class TitularData
{
    public function __construct(
        public string $email,
        public string $name,
        public string $kind,
        public ?string $agendaColor = null,
        public ?string $croNumber = null,
        public ?string $croState = null,
    ) {}
}
