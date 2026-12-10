<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

/**
 * The Horizon dashboard shows job payloads of every account, so the application never
 * serves it (D-002, ADR-0016), not even in the local environment. Exposing it in the
 * backoffice, behind IP + password + 2FA, is decided in phase 2.
 */
final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(static fn (): bool => false);
    }

    protected function gate(): void
    {
        Gate::define('viewHorizon', static fn (): bool => false);
    }
}
