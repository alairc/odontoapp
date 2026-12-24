<?php

declare(strict_types=1);

namespace App\Modules;

/**
 * One entry of config/modules.php (ADR-0001 §8): where the module lives and which
 * PostgreSQL schema it owns.
 */
final readonly class Module
{
    public function __construct(
        public string $name,
        public string $schema,
        /** @var class-string|null */
        public ?string $provider,
        public bool $isShared,
    ) {}

    public function namespace(): string
    {
        return 'OdontoApp\\'.$this->name;
    }

    /** Path relative to the backend root. */
    public function path(): string
    {
        return 'src/'.$this->name;
    }

    public function migrationsPath(): string
    {
        return $this->path().'/Infrastructure/Migrations';
    }

    public function layer(string $layer): string
    {
        return $this->namespace().'\\'.$layer;
    }
}
