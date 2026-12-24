<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Interfaces\Filament\Pages;

use Filament\Pages\SimplePage;
use OdontoApp\Backoffice\Application\Login\GetLoginStep;
use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ShowsDomainErrors;
use OdontoApp\Backoffice\Interfaces\Filament\LoginSteps;

/**
 * A screen of one step of the login. Opened at the wrong step (or with no login
 * in progress), it sends the operator to the right one (CA-BKO-012).
 */
abstract class StepPage extends SimplePage
{
    use ShowsDomainErrors;

    abstract protected function step(): OnboardingStep;

    /** @return bool false when the operator was sent to another screen */
    protected function ensureStep(GetLoginStep $getStep): bool
    {
        $current = $getStep->handle();

        if ($current !== $this->step()) {
            $this->redirect(LoginSteps::url($current));

            return false;
        }

        return true;
    }

    /** The login expired or moved to another step meanwhile: back to the right screen. */
    protected function followUp(GetLoginStep $getStep): void
    {
        $this->redirect(LoginSteps::url($getStep->handle()));
    }
}
