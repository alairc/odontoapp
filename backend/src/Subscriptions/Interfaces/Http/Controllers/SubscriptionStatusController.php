<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Subscriptions\Application\ShowSubscriptionStatus\ShowSubscriptionStatus;

/** GET /api/v1/subscription/status: the situation of the account, open while it is delinquent (RN-ASS-062). */
final readonly class SubscriptionStatusController
{
    public function __construct(
        private ShowSubscriptionStatus $showStatus,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->showStatus->handle($this->actor->get())], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
