<?php

declare(strict_types=1);

use App\Modules\ModuleRegistry;
use Illuminate\Support\Str;

/*
| PostgreSQL only: SQLite and MySQL are not allowed (ADR-0001, ADR-0003).
| One connection per database role (ADR-0004 §4). Same database and options,
| different credentials.
*/
$searchPath = ModuleRegistry::fromFile(__DIR__.'/modules.php')->searchPath();

$pgsql = static fn (string $username, string $password): array => [
    'driver' => 'pgsql',
    'url' => env('DB_URL'),
    'host' => env('DB_HOST', 'postgres'),
    'port' => env('DB_PORT', '5432'),
    'database' => env('DB_DATABASE', 'odonto'),
    'username' => $username,
    'password' => $password,
    'charset' => 'utf8',
    'prefix' => '',
    'prefix_indexes' => true,
    // Built from config/modules.php: business schemas, shared, public (ADR-0001).
    'search_path' => $searchPath,
    'sslmode' => env('DB_SSLMODE', 'prefer'),
    'timezone' => 'UTC',
];

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'pgsql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        // API, SPA and application queues. RLS applies (ADR-0004).
        'pgsql' => $pgsql((string) env('DB_USERNAME', 'odonto_app'), (string) env('DB_PASSWORD', '')),

        // Migrations only: owner of every table (DDL).
        'pgsql_migrator' => $pgsql((string) env('DB_MIGRATOR_USERNAME', 'odonto_migrator'), (string) env('DB_MIGRATOR_PASSWORD', '')),

        // Backoffice requests (ADR-0016): no grants on clinical schemas.
        'pgsql_backoffice' => $pgsql((string) env('DB_BACKOFFICE_USERNAME', 'odonto_backoffice'), (string) env('DB_BACKOFFICE_PASSWORD', '')),

        // Cross-account jobs listed in config/system-jobs.php (BYPASSRLS).
        'pgsql_system' => $pgsql((string) env('DB_SYSTEM_USERNAME', 'odonto_system'), (string) env('DB_SYSTEM_PASSWORD', '')),

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        // Fixed in public: never created inside a module schema.
        'table' => 'public.migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
