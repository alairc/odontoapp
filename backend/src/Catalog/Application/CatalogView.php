<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application;

use OdontoApp\Catalog\Domain\Groups\ProcedureGroup;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\ValueObject\Price;

/**
 * The catalog as the API shows it.
 *
 * @phpstan-type ProcedureGroupData array{id: string, name: string, procedures: int, version: int}
 * @phpstan-type ProcedureData array{id: string, group_id: string, name: string, code: string|null, tuss_code: string|null, active: bool, version: int}
 * @phpstan-type PricedProcedureData array{id: string, group_id: string, name: string, code: string|null, tuss_code: string|null, active: bool, version: int, price_cents: int|null}
 * @phpstan-type PriceTableData array{id: string, name: string, active: bool, particular: bool, version: int}
 */
final class CatalogView
{
    /**
     * @param  int  $procedures  active or inactive, not the removed ones
     * @return ProcedureGroupData
     */
    public static function group(ProcedureGroup $group, int $procedures): array
    {
        return [
            'id' => $group->id()->value,
            'name' => $group->name()->value,
            'procedures' => $procedures,
            'version' => $group->version(),
        ];
    }

    /**
     * @return ProcedureData
     */
    public static function procedure(Procedure $procedure): array
    {
        return [
            'id' => $procedure->id()->value,
            'group_id' => $procedure->groupId()->value,
            'name' => $procedure->name()->value,
            'code' => $procedure->code()?->value,
            'tuss_code' => $procedure->tuss()?->value,
            'active' => $procedure->isActive(),
            'version' => $procedure->version(),
        ];
    }

    /**
     * The procedure with its price in a table, or null when it has none there (RN-CAT-015).
     *
     * @return PricedProcedureData
     */
    public static function pricedProcedure(Procedure $procedure, ?Price $price): array
    {
        return [...self::procedure($procedure), 'price_cents' => $price?->cents()];
    }

    /**
     * @return PriceTableData
     */
    public static function priceTable(PriceTable $table): array
    {
        return [
            'id' => $table->id()->value,
            'name' => $table->name()->value,
            'active' => $table->isActive(),
            'particular' => $table->isParticular(),
            'version' => $table->version(),
        ];
    }
}
