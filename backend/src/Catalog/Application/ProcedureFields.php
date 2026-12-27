<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application;

use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Domain\ValueObject\ProcedureCode;
use OdontoApp\Catalog\Domain\ValueObject\TussCode;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The fields of a procedure once CatalogRules accepted them (RN-CAT-002). */
final readonly class ProcedureFields
{
    public function __construct(
        public Uuid $groupId,
        public CatalogName $name,
        public ?ProcedureCode $code,
        public ?TussCode $tuss,
        public bool $active,
    ) {}
}
