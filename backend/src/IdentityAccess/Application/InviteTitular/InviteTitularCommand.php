<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\InviteTitular;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The titular of a new account, as typed in the backoffice (RN-IAM-010, RN-IAM-014). */
final readonly class InviteTitularCommand
{
    public function __construct(
        public Uuid $clinicId,
        public string $email,
        public string $name,
        public string $kind,
        public ?string $agendaColor = null,
        public ?string $croNumber = null,
        public ?string $croState = null,
        /** The backoffice operator, for the audit trail (ADR-0016). */
        public ?Uuid $invitedBy = null,
    ) {}
}
