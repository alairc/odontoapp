<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\ModuleRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * Loads each module declared in config/modules.php: its service provider and
 * its migrations (ADR-0001 §8). Glue only.
 */
final class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            ModuleRegistry::class,
            fn (): ModuleRegistry => ModuleRegistry::fromFile($this->app->configPath('modules.php')),
        );

        foreach ($this->registry()->all() as $module) {
            if ($module->provider !== null) {
                $this->app->register($module->provider);
            }
        }
    }

    public function boot(): void
    {
        foreach ($this->registry()->all() as $module) {
            $path = $this->app->basePath($module->migrationsPath());

            if (is_dir($path)) {
                $this->loadMigrationsFrom($path);
            }
        }
    }

    private function registry(): ModuleRegistry
    {
        return $this->app->make(ModuleRegistry::class);
    }
}
