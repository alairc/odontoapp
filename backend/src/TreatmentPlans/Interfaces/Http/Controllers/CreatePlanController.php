<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\CreatePlan;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\PlanRequest;

/** POST /api/v1/patients/{patient}/treatment-plans: a new budget, with plans.create (RN-PLA-020). */
final readonly class CreatePlanController
{
    public function __construct(
        private CreatePlan $createPlan,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PlanRequest $request, string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->createPlan->handle($this->actor->get(), new Uuid($patient), $request->plan())], 201);
    }
}
