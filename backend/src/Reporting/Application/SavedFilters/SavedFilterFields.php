<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\SavedFilters;

use OdontoApp\Reporting\Domain\SavedFilters\FilterName;
use OdontoApp\Reporting\Domain\SavedFilters\ReportCriteria;
use OdontoApp\Shared\Domain\Document\PageOrientation;

/** What a saved filter keeps, checked. */
final readonly class SavedFilterFields
{
    public function __construct(
        public FilterName $name,
        public ReportCriteria $criteria,
        public PageOrientation $orientation,
    ) {}
}
