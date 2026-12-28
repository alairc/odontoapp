<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\SavedFilters\ChangeSavedFilter;
use OdontoApp\Reporting\Interfaces\Http\Requests\SavedFilterRequest;
use OdontoApp\Reporting\Interfaces\Http\SavedFilterResource;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/saved-filters/{filter}: renames and updates a filter; the report stays (RN-REL-026). */
final readonly class ChangeSavedFilterController
{
    public function __construct(
        private ChangeSavedFilter $changeFilter,
        private CurrentActor $actor,
    ) {}

    public function __invoke(SavedFilterRequest $request, string $filter): JsonResponse
    {
        return new JsonResponse(['data' => SavedFilterResource::of($this->changeFilter->handle($this->actor->get(), new Uuid($filter), $request->savedFilter()))]);
    }
}
