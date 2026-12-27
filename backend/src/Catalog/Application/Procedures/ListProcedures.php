<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Procedures;

use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Domain\Prices\PriceRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\Procedures\ProcedureFilter;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The procedures of the clinic that match the filter, by group name and then
 * by name; the removed ones never come (RN-CAT-016, RN-CAT-019). With a price
 * table, each one comes with its price there, or null (RN-CAT-015).
 *
 * @phpstan-import-type ProcedureData from CatalogView
 * @phpstan-import-type PricedProcedureData from CatalogView
 */
#[NoPermissionRequired(reason: 'Reading the catalog needs no key: every user of the clinic sees it (RN-CAT-020, D-086).')]
final readonly class ListProcedures
{
    public function __construct(
        private ProcedureRepository $procedures,
        private PriceTableRepository $tables,
        private PriceRepository $prices,
    ) {}

    /**
     * @return list<ProcedureData>|list<PricedProcedureData>
     *
     * @throws DomainException PRICE_TABLE_NOT_FOUND
     */
    public function handle(ProcedureFilter $filter): array
    {
        $procedures = $this->procedures->search($filter);

        if (! $filter->tableId instanceof Uuid) {
            return array_map(static fn (Procedure $procedure): array => CatalogView::procedure($procedure), $procedures);
        }

        $prices = $this->prices->pricesOf($this->tables->get($filter->tableId)->id());

        return array_map(
            static fn (Procedure $procedure): array => CatalogView::pricedProcedure($procedure, $prices[$procedure->id()->value] ?? null),
            $procedures,
        );
    }
}
