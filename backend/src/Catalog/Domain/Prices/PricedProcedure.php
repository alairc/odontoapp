<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\Prices;

use OdontoApp\Catalog\Domain\ValueObject\Price;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** A procedure that has a price in a table, as the adjustment sees it (RN-CAT-018). */
final readonly class PricedProcedure
{
    public function __construct(
        public Uuid $procedureId,
        public string $name,
        public bool $active,
        public Price $price,
    ) {}
}
