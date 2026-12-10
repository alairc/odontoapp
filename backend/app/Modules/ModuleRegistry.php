<?php

declare(strict_types=1);

namespace App\Modules;

use InvalidArgumentException;

/**
 * Reads config/modules.php. Plain PHP on purpose: config/database.php and the
 * architecture tests use it before (or without) the Laravel container.
 */
final readonly class ModuleRegistry
{
    /** Layers of every module (ADR-0001 §3). */
    public const array LAYERS = ['Domain', 'Application', 'Infrastructure', 'Interfaces', 'Contracts'];

    /** Schemas that no module may claim. */
    private const array RESERVED_SCHEMAS = ['public', 'information_schema', 'pg_catalog', 'pg_toast'];

    /**
     * @param  list<Module>  $modules  business modules, without the shared kernel
     */
    private function __construct(
        public Module $shared,
        public array $modules,
    ) {}

    public static function fromFile(string $file): self
    {
        $config = require $file;

        if (! is_array($config)) {
            throw new InvalidArgumentException("{$file} must return an array.");
        }

        return self::fromArray($config);
    }

    /**
     * @param  array<mixed>  $config
     */
    public static function fromArray(array $config): self
    {
        $shared = $config['shared'] ?? null;
        $modules = $config['modules'] ?? null;

        if (! is_array($shared) || ! is_array($modules)) {
            throw new InvalidArgumentException('config/modules.php needs the "shared" and "modules" keys.');
        }

        $sharedModule = self::module((string) ($shared['name'] ?? ''), $shared, isShared: true);

        $list = [];
        foreach ($modules as $name => $entry) {
            if (! is_string($name) || ! is_array($entry)) {
                throw new InvalidArgumentException('Each module is "<Name>" => [schema, provider].');
            }
            $list[] = self::module($name, $entry, isShared: false);
        }

        $registry = new self($sharedModule, $list);
        $registry->assertUnique();

        return $registry;
    }

    /**
     * Shared kernel first, then the business modules.
     *
     * @return list<Module>
     */
    public function all(): array
    {
        return [$this->shared, ...$this->modules];
    }

    /**
     * Every schema owned by a module, shared included.
     *
     * @return list<string>
     */
    public function schemas(): array
    {
        return array_map(static fn (Module $module): string => $module->schema, $this->all());
    }

    /**
     * Database search_path: business schemas, then shared, then public (ADR-0001).
     */
    public function searchPath(): string
    {
        $schemas = array_map(static fn (Module $module): string => $module->schema, $this->modules);

        return implode(',', [...$schemas, $this->shared->schema, 'public']);
    }

    /**
     * @param  array<mixed>  $entry
     */
    private static function module(string $name, array $entry, bool $isShared): Module
    {
        if (preg_match('/^[A-Z][A-Za-z]+$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid module name \"{$name}\": use PascalCase.");
        }

        $schema = $entry['schema'] ?? null;
        if (! is_string($schema) || preg_match('/^[a-z][a-z_]*$/', $schema) !== 1) {
            throw new InvalidArgumentException("Module {$name}: schema must be snake_case.");
        }

        if (in_array($schema, self::RESERVED_SCHEMAS, true)) {
            throw new InvalidArgumentException("Module {$name}: schema \"{$schema}\" is reserved.");
        }

        $provider = $entry['provider'] ?? null;
        if ($provider !== null && ! is_string($provider)) {
            throw new InvalidArgumentException("Module {$name}: provider must be a class name or null.");
        }

        /** @var class-string|null $provider */
        return new Module($name, $schema, $provider, $isShared);
    }

    private function assertUnique(): void
    {
        $names = array_map(static fn (Module $module): string => $module->name, $this->all());

        foreach (['name' => $names, 'schema' => $this->schemas()] as $field => $values) {
            $repeated = array_keys(array_filter(array_count_values($values), static fn (int $count): bool => $count > 1));

            if ($repeated !== []) {
                throw new InvalidArgumentException("Repeated module {$field}: ".implode(', ', $repeated).'.');
            }
        }
    }
}
