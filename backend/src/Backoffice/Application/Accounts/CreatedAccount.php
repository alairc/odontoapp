<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The account created and, when the invitation of the titular failed after
 * the account was saved (a race on the e-mail), why: the account shows "sem
 * titular" and the operator invites again (Q4). When only the e-mail did not go
 * out, the invitation exists and emailed is false (RN-NOT-006).
 * The plan may be deactivated meanwhile: planFailure says why, and the account
 * shows "sem plano" (RN-ASS-025).
 */
final readonly class CreatedAccount
{
    public function __construct(
        public Uuid $clinicId,
        public ?DomainException $invitationFailure = null,
        public ?DomainException $planFailure = null,
        public bool $emailed = true,
    ) {}
}
