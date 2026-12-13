<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Domain;

/**
 * What an operator must do after the password before reaching any screen
 * (RN-BKO-011, CA-BKO-012): change the provisional password, then register the
 * authenticator; an operator with both done types the code.
 */
enum OnboardingStep: string
{
    case ChangePassword = 'change_password';
    case EnrollAuthenticator = 'enroll_authenticator';
    case EnterCode = 'enter_code';
}
