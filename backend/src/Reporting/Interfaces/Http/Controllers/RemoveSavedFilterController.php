<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\SavedFilters\RemoveSavedFilter;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/saved-filters/{filter}: removes a filter of the user (RN-REL-026). */
final readonly class RemoveSavedFilterController
{
    public function __construct(
        private RemoveSavedFilter $removeFilter,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $filter): Response
    {
        $this->removeFilter->handle($this->actor->get(), new Uuid($filter));

        return new Response(status: 204);
    }
}
