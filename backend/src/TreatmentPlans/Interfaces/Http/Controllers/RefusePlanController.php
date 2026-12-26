<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\RefusePlan;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\RefusalRequest;

/** POST /api/v1/treatment-plans/{plan}/refusal: the patient refused the budget (RN-PLA-024). */
final readonly class RefusePlanController
{
    public function __construct(
        private RefusePlan $refusePlan,
        private CurrentActor $actor,
    ) {}

    public function __invoke(RefusalRequest $input, string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->refusePlan->handle($this->actor->get(), new Uuid($plan), $input->version(), $input->reason())]);
    }
}
