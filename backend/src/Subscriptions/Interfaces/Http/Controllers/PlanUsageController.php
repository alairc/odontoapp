<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Subscriptions\Application\ShowPlanUsage\ShowPlanUsage;

/** GET /api/v1/subscription/usage: the use of each limit of the plan (RN-ASS-012). */
final readonly class PlanUsageController
{
    public function __construct(
        private ShowPlanUsage $showUsage,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->showUsage->handle($this->actor->get())]);
    }
}
