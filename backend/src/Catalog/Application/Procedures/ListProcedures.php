<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Procedures;

use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\Procedures\ProcedureFilter;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The procedures of the clinic that match the filter, by group name and then
 * by name; the removed ones never come (RN-CAT-016, RN-CAT-019).
 *
 * @phpstan-import-type ProcedureData from CatalogView
 */
#[NoPermissionRequired(reason: 'Reading the catalog needs no key: every user of the clinic sees it (RN-CAT-020, D-086).')]
final readonly class ListProcedures
{
    public function __construct(private ProcedureRepository $procedures) {}

    /**
     * @return list<ProcedureData>
     */
    public function handle(ProcedureFilter $filter): array
    {
        return array_map(static fn (Procedure $procedure): array => CatalogView::procedure($procedure), $this->procedures->search($filter));
    }
}
