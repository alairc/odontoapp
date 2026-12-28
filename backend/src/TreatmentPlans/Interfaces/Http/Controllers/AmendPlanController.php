<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\AmendPlan;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\AmendmentRequest;

/** POST /api/v1/treatment-plans/{plan}/amendments: amends the items of an approved plan (RN-PLA-030, RN-PLA-033). */
final readonly class AmendPlanController
{
    public function __construct(
        private AmendPlan $amendPlan,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AmendmentRequest $input, string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->amendPlan->handle($this->actor->get(), new Uuid($plan), $input->toInput())], 201);
    }
}
