<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\PriceTables;

use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The price tables of the clinic, active and inactive: the Particular first,
 * then by name (RN-CAT-013).
 *
 * @phpstan-import-type PriceTableData from CatalogView
 */
#[NoPermissionRequired(reason: 'Reading the catalog needs no key: every user of the clinic sees it (RN-CAT-020, D-086).')]
final readonly class ListPriceTables
{
    public function __construct(private PriceTableRepository $tables) {}

    /**
     * @return list<PriceTableData>
     */
    public function handle(): array
    {
        return array_map(static fn (PriceTable $table): array => CatalogView::priceTable($table), $this->tables->all());
    }
}
