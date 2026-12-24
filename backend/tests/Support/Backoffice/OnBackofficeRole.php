<?php

declare(strict_types=1);

namespace Tests\Support\Backoffice;

use OdontoApp\Backoffice\Interfaces\Http\Middleware\GuardBackofficeHost;

/**
 * What GuardBackofficeHost does for a request to the backoffice (T-099): the
 * default connection is odonto_backoffice while the work runs. Livewire::test
 * and the use case tests run no middleware, so they call this.
 */
final class OnBackofficeRole
{
    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public static function run(callable $work): mixed
    {
        $previous = config('database.default');
        config(['database.default' => GuardBackofficeHost::CONNECTION]);

        try {
            return $work();
        } finally {
            config(['database.default' => $previous]);
        }
    }

    /** For a whole test (Livewire): until the end of the test, the backoffice role. */
    public static function enter(): void
    {
        config(['database.default' => GuardBackofficeHost::CONNECTION]);
    }
}
