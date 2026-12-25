<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\Prices;

use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\ValueObject\Price;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The prices of the procedures in the price tables of the current clinic
 * (RN-CAT-003, RN-CAT-015). A procedure without a row in a table has no
 * price there. Removing a table removes its prices.
 */
interface PriceRepository
{
    /**
     * Every price of the table.
     *
     * @return array<string, Price> procedure id => price
     */
    public function pricesOf(Uuid $tableId): array;

    /** The price of the procedure in the table, or null when it has none. */
    public function priceOf(Uuid $tableId, Uuid $procedureId): ?Price;

    /** Sets the price of the procedure in the table, or takes it away with null. */
    public function set(PriceTable $table, Uuid $procedureId, ?Price $price): void;

    /**
     * The procedures not removed that have a price in the table, by name: of
     * the group, or the chosen ones; the inactive ones only when asked
     * (RN-CAT-018).
     *
     * @param  list<Uuid>  $procedureIds  empty: every procedure
     * @return list<PricedProcedure>
     */
    public function priced(Uuid $tableId, ?Uuid $groupId, array $procedureIds, bool $withInactive): array;

    /**
     * The current prices of the given procedures in the table, locked until
     * the transaction ends (RN-CAT-018: confirming checks them).
     *
     * @param  list<Uuid>  $procedureIds
     * @return array<string, Price> procedure id => price; the ones without price are left out
     */
    public function lock(Uuid $tableId, array $procedureIds): array;
}
