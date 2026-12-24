<?php

declare(strict_types=1);

namespace Tests\Architecture\Support;

use App\Modules\Module;
use App\Modules\ModuleRegistry;

/**
 * What the architecture tests look at: the module list and the groups of files
 * each rule applies to. Paths are relative to the backend root.
 */
final class Codebase
{
    private static ?SourceScanner $scanner = null;

    public static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    public static function modules(): ModuleRegistry
    {
        return ModuleRegistry::fromFile(self::root().'/config/modules.php');
    }

    public static function scanner(): SourceScanner
    {
        return self::$scanner ??= new SourceScanner(self::root());
    }

    /**
     * All application code: what runs in production.
     *
     * @return list<string>
     */
    public static function applicationCode(): array
    {
        return self::scanner()->files(['app', 'src', 'routes', 'database', 'config', 'bootstrap/app.php', 'bootstrap/providers.php', 'public']);
    }

    /**
     * Application code except config/, where env() belongs (S-05).
     *
     * @return list<string>
     */
    public static function codeOutsideConfig(): array
    {
        return self::scanner()->files(['app', 'src', 'routes', 'database', 'bootstrap/app.php', 'bootstrap/providers.php', 'public']);
    }

    /**
     * Domain and Application layers of every module, shared kernel included.
     *
     * @return list<string>
     */
    public static function domainAndApplication(): array
    {
        $paths = [];
        foreach (self::modules()->all() as $module) {
            $paths[] = $module->path().'/Domain';
            $paths[] = $module->path().'/Application';
        }

        return self::scanner()->files($paths);
    }

    /**
     * @return list<string>
     */
    public static function domain(): array
    {
        return self::scanner()->files(array_map(static fn (Module $module): string => $module->path().'/Domain', self::modules()->all()));
    }

    /**
     * Migrations of one module.
     *
     * @return list<string>
     */
    public static function migrationsOf(Module $module): array
    {
        return self::scanner()->files([$module->migrationsPath()]);
    }

    /**
     * Infrastructure of one module, migrations included.
     *
     * @return list<string>
     */
    public static function infrastructureOf(Module $module): array
    {
        return self::scanner()->files([$module->path().'/Infrastructure']);
    }

    /**
     * Test code, without the fixtures that exist to break the rules on purpose.
     *
     * @return list<string>
     */
    public static function tests(): array
    {
        return self::scanner()->files(['tests'], ['tests/Architecture/Fixtures']);
    }
}
