<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\ChangePlan;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\PlanRequest;

/** PUT /api/v1/treatment-plans/{plan}: changes a budget, by its responsible or with plans.edit_any (RN-PLA-031). */
final readonly class ChangePlanController
{
    public function __construct(
        private ChangePlan $changePlan,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PlanRequest $request, string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->changePlan->handle($this->actor->get(), new Uuid($plan), $request->version(), $request->plan())]);
    }
}
