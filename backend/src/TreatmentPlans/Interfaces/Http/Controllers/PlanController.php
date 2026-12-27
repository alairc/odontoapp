<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\ShowPlan;

/** GET /api/v1/treatment-plans/{plan}: one plan, with plans.view (RN-PLA-005). */
final readonly class PlanController
{
    public function __construct(
        private ShowPlan $showPlan,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->showPlan->handle($this->actor->get(), new Uuid($plan))]);
    }
}
