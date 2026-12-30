<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The account created and, when the invitation of the titular failed after
 * the account was saved (a race on the e-mail, the mail server), why: the
 * account shows "sem titular" and the operator invites again (Q4). The same for
 * the plan, deactivated meanwhile: the account shows "sem plano" (RN-ASS-025).
 */
final readonly class CreatedAccount
{
    public function __construct(
        public Uuid $clinicId,
        public ?DomainException $invitationFailure = null,
        public ?DomainException $planFailure = null,
    ) {}
}
