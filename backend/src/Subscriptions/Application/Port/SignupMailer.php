<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

use OdontoApp\Subscriptions\Domain\Signup\Signup;
use OdontoApp\Subscriptions\Domain\Signup\SignupToken;

/** The e-mails of a sign-up, before there is an account. */
interface SignupMailer
{
    /**
     * The link that confirms the e-mail (RN-ASS-021). It carries a secret, so it goes out at once (RN-NOT-002).
     *
     * @return bool false when it did not go out (RN-NOT-006)
     */
    public function confirmation(Signup $signup, SignupToken $token): bool;

    /** "Cadastro recebido, em análise" (RN-ASS-024). Inside the transaction of the confirmation. */
    public function received(Signup $signup): void;

    /** The standard message of a refused or expired request (RN-ASS-032, RN-ASS-033). Inside the transaction of the decision. */
    public function refused(Signup $signup): void;
}
