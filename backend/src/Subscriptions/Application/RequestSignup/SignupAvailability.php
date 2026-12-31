<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\RequestSignup;

use OdontoApp\Clinics\Contracts\Accounts\AccountRegistration;
use OdontoApp\IdentityAccess\Contracts\Signup\LoginEmails;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupRepository;

/** RN-ASS-022: one account for each CPF or CNPJ, and one login for each e-mail, counting the requests in analysis. */
final readonly class SignupAvailability
{
    public function __construct(
        private AccountRegistration $accounts,
        private LoginEmails $emails,
        private SignupRepository $signups,
    ) {}

    /**
     * @throws DomainException SIGNUP_NOT_POSSIBLE, the same for every cause
     */
    public function assertAvailable(string $document, Email $email): void
    {
        if ($this->accounts->documentInUse($document) || $this->emails->inUse($email) || $this->signups->isTaken($document, $email->value)) {
            throw Signup::notPossible();
        }
    }
}
