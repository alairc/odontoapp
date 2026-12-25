<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application;

/** The fields of a procedure as typed, checked by CatalogRules (RN-CAT-002). */
final readonly class ProcedureInput
{
    public function __construct(
        public ?string $groupId,
        public ?string $name,
        public ?string $code,
        public ?string $tussCode,
        public bool $active = true,
    ) {}
}
