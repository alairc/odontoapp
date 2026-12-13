<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Login;

use OdontoApp\Backoffice\Domain\OnboardingStep;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/** Which screen the login in progress needs now, or null when there is none (RN-BKO-011). */
#[NoPermissionRequired(reason: 'Reads only the login in progress of this session.')]
final readonly class GetLoginStep
{
    public function __construct(private PendingLogin $pending) {}

    public function handle(): ?OnboardingStep
    {
        return $this->pending->step();
    }
}
