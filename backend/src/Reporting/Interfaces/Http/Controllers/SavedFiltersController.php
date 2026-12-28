<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\SavedFilters\ListSavedFilters;
use OdontoApp\Reporting\Interfaces\Http\SavedFilterResource;

/** GET /api/v1/saved-filters: the filters the user saved for the reports (RN-REL-026). */
final readonly class SavedFiltersController
{
    public function __construct(
        private ListSavedFilters $listFilters,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => array_map(SavedFilterResource::of(...), $this->listFilters->handle($this->actor->get()))]);
    }
}
