<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Port;

/** How a login attempt ended (RN-BKO-006). */
enum LoginOutcome: string
{
    case PasswordInvalid = 'password_invalid';
    case Locked = 'locked';
    case Disabled = 'disabled';
    case PasswordAccepted = 'password_accepted';
    case CodeInvalid = 'code_invalid';
    case Succeeded = 'succeeded';
}
