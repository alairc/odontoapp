<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\SavedFilters\ListRecentReports;
use OdontoApp\Shared\Interfaces\Http\Iso8601;

/** GET /api/v1/recent-reports: the last different reports the user generated (RN-REL-026). */
final readonly class RecentReportsController
{
    public function __construct(
        private ListRecentReports $listRecent,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => array_map(static fn (array $recent): array => [
            ...$recent,
            'generated_at' => Iso8601::utc($recent['generated_at']),
            'filters' => (object) $recent['filters'],
        ], $this->listRecent->handle($this->actor->get()))]);
    }
}
