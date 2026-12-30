<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Subscriptions\Application\ChangePlan\ListPlanChanges;

/** GET /api/v1/subscription/plan-changes: the requests of the clinic, the newest first (RN-ASS-072). */
final readonly class PlanChangesController
{
    public function __construct(
        private ListPlanChanges $list,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->list->handle($this->actor->get())]);
    }
}
