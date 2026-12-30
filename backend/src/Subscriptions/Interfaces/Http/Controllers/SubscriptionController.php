<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Subscriptions\Application\ShowSubscription\ShowSubscription;

/** GET /api/v1/subscription: the plan hired and the next invoice; null without a plan (RN-ASS-072). */
final readonly class SubscriptionController
{
    public function __construct(
        private ShowSubscription $showSubscription,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->showSubscription->handle($this->actor->get())]);
    }
}
