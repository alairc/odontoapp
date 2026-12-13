<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament;

use Filament\Facades\Filament;
use OdontoApp\Backoffice\Domain\OnboardingStep;

/** The screen of each step of the login (RN-BKO-009, RN-BKO-011). */
final class LoginSteps
{
    public const string CHANGE_PASSWORD = 'filament.backoffice.auth.change-password';

    public const string ENROLL = 'filament.backoffice.auth.enroll-authenticator';

    public const string SECOND_FACTOR = 'filament.backoffice.auth.second-factor';

    public static function url(?OnboardingStep $step): string
    {
        return match ($step) {
            OnboardingStep::ChangePassword => route(self::CHANGE_PASSWORD),
            OnboardingStep::EnrollAuthenticator => route(self::ENROLL),
            OnboardingStep::EnterCode => route(self::SECOND_FACTOR),
            null => Filament::getLoginUrl() ?? '/',
        };
    }
}
