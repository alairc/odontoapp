<?php

declare(strict_types=1);

namespace Tests\Support\Authorization;

use Illuminate\Support\Facades\Route;

/**
 * Example routes for the self-tests of PermissionRouteProbe: one whose use case
 * checks users.view, and one whose use case declares it but never checks.
 */
final class ExampleGuardedRoutes
{
    public const string PREFIX = 'api/v1/_test/guarded/';

    public static function register(): void
    {
        Route::middleware(['api', 'auth'])->group(function (): void {
            Route::get(self::PREFIX.'checked', ExampleCheckedController::class);
            Route::get(self::PREFIX.'unchecked', ExampleUncheckedController::class);
        });
    }
}
