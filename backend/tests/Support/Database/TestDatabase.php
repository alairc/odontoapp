<?php

declare(strict_types=1);

namespace Tests\Support\Database;

use RuntimeException;

/**
 * The database of this test process (D-089): odonto_test, or odonto_test_<n> when
 * Pest runs in parallel and gives each process a TEST_TOKEN. The numbered ones are
 * created and migrated by scripts/test-databases.sh, with the same owner, grants and
 * RLS policies.
 */
final class TestDatabase
{
    public const string BASE = 'odonto_test';

    public static function name(string|false $token): string
    {
        if ($token === false || $token === '') {
            return self::BASE;
        }

        if (preg_match('/^[1-9][0-9]?$/D', $token) !== 1) {
            throw new RuntimeException("Unexpected TEST_TOKEN: {$token}");
        }

        return self::BASE.'_'.$token;
    }

    /** Points every connection of config/database.php to the database of this process. */
    public static function select(): void
    {
        $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = self::name(getenv('TEST_TOKEN'));
    }

    /**
     * A mutant of a parallel run finds its database migrated by the Makefile, so it
     * does not migrate again. Every other process migrates its own database.
     */
    public static function isAlreadyMigrated(string|false $token, string|false $mutatedFile): bool
    {
        return self::name($token) !== self::BASE && $mutatedFile !== false;
    }
}
