<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Groups;

use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroup;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The procedure groups of the clinic, by name, each with how many procedures
 * it has (RN-CAT-001, RN-CAT-017).
 *
 * @phpstan-import-type ProcedureGroupData from CatalogView
 */
#[NoPermissionRequired(reason: 'Reading the catalog needs no key: every user of the clinic sees it (RN-CAT-020, D-086).')]
final readonly class ListProcedureGroups
{
    public function __construct(
        private ProcedureGroupRepository $groups,
        private ProcedureRepository $procedures,
    ) {}

    /**
     * @return list<ProcedureGroupData>
     */
    public function handle(): array
    {
        $counts = $this->procedures->countByGroup();

        return array_map(
            static fn (ProcedureGroup $group): array => CatalogView::group($group, $counts[$group->id()->value] ?? 0),
            $this->groups->all(),
        );
    }
}
