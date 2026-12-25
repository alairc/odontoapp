<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\PriceTables;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The price tables of the current clinic (RN-CAT-013). */
interface PriceTableRepository
{
    /** @throws DomainException PRICE_TABLE_NOT_FOUND (404) */
    public function get(Uuid $id): PriceTable;

    /** @throws DomainException VERSION_CONFLICT, or VALIDATION_FAILED when another table took the name */
    public function save(PriceTable $table): void;

    /** @throws DomainException VERSION_CONFLICT */
    public function remove(PriceTable $table): void;

    /**
     * Every table of the clinic: the Particular first, then by name.
     *
     * @return list<PriceTable>
     */
    public function all(): array;

    /** Whether another table of the clinic has this name key (CatalogName::key()). */
    public function nameTaken(string $key, Uuid $except): bool;
}
