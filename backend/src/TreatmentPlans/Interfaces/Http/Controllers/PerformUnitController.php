<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\PerformUnit;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ExecutionRequest;

/** POST /api/v1/treatment-plans/{plan}/items/{item}/executions: one unit of the item done (RN-PLA-014). */
final readonly class PerformUnitController
{
    public function __construct(
        private PerformUnit $performUnit,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ExecutionRequest $input, string $plan, string $item): JsonResponse
    {
        return new JsonResponse(['data' => $this->performUnit->handle(
            $this->actor->get(),
            new Uuid($plan),
            new Uuid($item),
            $input->version(),
            $input->performedOn(),
            $input->professionalId(),
        )], 201);
    }
}
