<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\Database\TestDatabase;

/**
 * Base of the database suites (Integration, Feature, Concurrency), ADR-0003 §2.
 *
 * - Migrations run once per process, as odonto_migrator (the table owner), on
 *   odonto_test: the same schemas, grants and RLS policies as production. In parallel,
 *   each process has its own odonto_test_<n> (TestDatabase, D-089).
 * - Tests themselves connect as odonto_app (connection "pgsql"), so RLS applies.
 * - Test-only tables live in the "testing" schema (tests/Support/Migrations).
 * - Every module and test-only table is emptied before each test. Tests commit for real
 *   (no wrapping transaction): the outbox relay and the concurrency tests use
 *   other connections, which would not see uncommitted rows.
 */
abstract class TestCase extends BaseTestCase
{
    public const string MIGRATOR = 'pgsql_migrator';

    /** Tables that exist only for tests (tests/Support/Migrations), never a module. */
    public const string FIXTURE_SCHEMA = 'testing';

    private static bool $migrated = false;

    public function createApplication(): Application
    {
        TestDatabase::select();

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::$migrated = self::$migrated
            || TestDatabase::isAlreadyMigrated(getenv('TEST_TOKEN'), getenv('PEST_MUTATION_TESTING'));

        if (! self::$migrated) {
            $this->app->make('migrator')->path(__DIR__.'/Support/Migrations');
            $exit = Artisan::call('migrate:fresh', ['--database' => self::MIGRATOR, '--force' => true]);

            if ($exit !== 0) {
                throw new RuntimeException('migrate:fresh failed on '.TestDatabase::name(getenv('TEST_TOKEN')).': '.Artisan::output());
            }

            self::$migrated = true;
        }

        $this->emptyModuleTables();
    }

    private function emptyModuleTables(): void
    {
        $migrator = DB::connection(self::MIGRATOR);
        $schemas = [...$this->app->make(ModuleRegistry::class)->schemas(), self::FIXTURE_SCHEMA];

        $tables = array_map(
            static fn (object $row): string => '"'.$row->schemaname.'"."'.$row->tablename.'"',
            $migrator->select(
                'select schemaname, tablename from pg_tables where schemaname = any(?::text[]) order by 1, 2',
                ['{'.implode(',', $schemas).'}'],
            ),
        );

        if ($tables !== []) {
            $migrator->statement('truncate table '.implode(', ', $tables).' cascade');
        }
    }
}
