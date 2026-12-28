<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http;

use OdontoApp\Reporting\Application\SavedFilters\SavedFilterView;

/**
 * A saved filter as JSON: `filters` is always an object, even empty.
 *
 * @phpstan-import-type SavedFilterData from SavedFilterView
 */
final class SavedFilterResource
{
    /**
     * @param  SavedFilterData  $filter
     * @return array<string, mixed>
     */
    public static function of(array $filter): array
    {
        return [...$filter, 'filters' => (object) $filter['filters']];
    }
}
