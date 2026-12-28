<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

/** A saved filter as typed (RN-REL-026); the values by the names the report's route takes. */
final readonly class SavedFilterInput
{
    /**
     * @param  array<string, string|int>  $values  only what was filled in
     */
    public function __construct(
        public ?string $name,
        public array $values,
        public ?string $period,
        public ?string $orientation,
    ) {}
}
