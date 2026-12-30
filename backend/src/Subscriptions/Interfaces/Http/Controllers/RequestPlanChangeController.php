<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Subscriptions\Application\ChangePlan\RequestPlanChange;

/** POST /api/v1/subscription/plan-changes: the titular asks for another plan (201, RN-ASS-070). */
final readonly class RequestPlanChangeController
{
    public function __construct(
        private RequestPlanChange $requestChange,
        private CurrentActor $actor,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $planId = $request->input('plan_id');

        return new JsonResponse(['data' => ['request_id' => $this->requestChange->handle($this->actor->get(), is_string($planId) ? $planId : '')->value]], 201);
    }
}
