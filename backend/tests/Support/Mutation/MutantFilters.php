<?php

declare(strict_types=1);

namespace Tests\Support\Mutation;

/**
 * The tests a mutant runs, as `--filter` takes them. The plugin names every test that
 * covers the line, and some 500 names no longer compile as one regular expression:
 * PHPUnit then runs no test, and the plugin counts the mutant as killed (T-334). Past
 * 128 KiB, Linux does not even start the process.
 *
 * A list that does not compile becomes the classes of its tests. That runs every test
 * of the list, and a few more of the same classes.
 */
final class MutantFilters
{
    /**
     * @param  array<array-key, string>  $filters  as the plugin makes them: `ClassTest::(.*)name`
     * @return array<array-key, string>
     */
    public static function runnable(array $filters): array
    {
        $filters = array_unique($filters);

        if (self::compiles($filters)) {
            return $filters;
        }

        return array_values(array_unique(array_map(
            static fn (string $filter): string => strstr($filter, '::', true).'::',
            $filters,
        )));
    }

    /** @param  array<array-key, string>  $filters */
    private static function compiles(array $filters): bool
    {
        // PHPUnit reports even a warning silenced with @.
        set_error_handler(static fn (): bool => true);

        try {
            // The same expression as Pest\Mutate\MutationTest::start(), quotes included.
            return preg_match('"'.implode('|', $filters).'"', '') !== false;
        } finally {
            restore_error_handler();
        }
    }
}
