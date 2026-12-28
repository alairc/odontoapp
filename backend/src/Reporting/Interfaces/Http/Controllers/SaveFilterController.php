<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\SavedFilters\SaveFilter;
use OdontoApp\Reporting\Interfaces\Http\Requests\SavedFilterRequest;
use OdontoApp\Reporting\Interfaces\Http\SavedFilterResource;

/** POST /api/v1/saved-filters: keeps the filters of a report under a name (RN-REL-026). */
final readonly class SaveFilterController
{
    public function __construct(
        private SaveFilter $saveFilter,
        private CurrentActor $actor,
    ) {}

    public function __invoke(SavedFilterRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => SavedFilterResource::of($this->saveFilter->handle($this->actor->get(), $request->report(), $request->savedFilter()))], 201);
    }
}
