<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Reporting\Application\Dashboard\ViewDashboard;
use OdontoApp\Reporting\Interfaces\Http\Requests\DashboardRequest;

/** GET /api/v1/dashboard: the numbers of the clinic today (RN-REL-001). */
final readonly class DashboardController
{
    public function __construct(
        private ViewDashboard $viewDashboard,
        private CurrentActor $actor,
    ) {}

    public function __invoke(DashboardRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->viewDashboard->handle($this->actor->get(), $request->professional())]);
    }
}
