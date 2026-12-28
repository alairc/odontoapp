<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The filters the user saved, by report and name (RN-REL-026).
 *
 * @phpstan-import-type SavedFilterData from SavedFilterView
 */
#[NoPermissionRequired(reason: 'Each user sees only their own filters; opening one asks the permission of its report.')]
final readonly class ListSavedFilters
{
    public function __construct(
        private SavedFilterRepository $filters,
        private SavedFilterView $view,
    ) {}

    /**
     * @return list<SavedFilterData>
     */
    public function handle(Actor $actor): array
    {
        return array_map($this->view->of(...), $this->filters->of($actor->userId));
    }
}
