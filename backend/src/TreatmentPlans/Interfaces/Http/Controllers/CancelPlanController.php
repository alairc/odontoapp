<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\CancelPlan;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\CancellationRequest;

/** POST /api/v1/treatment-plans/{plan}/cancellation: cancels an approved plan, with refund and retention (RN-PLA-040, RN-PLA-041). */
final readonly class CancelPlanController
{
    public function __construct(
        private CancelPlan $cancelPlan,
        private CurrentActor $actor,
    ) {}

    public function __invoke(CancellationRequest $input, string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->cancelPlan->handle($this->actor->get(), new Uuid($plan), $input->toInput())]);
    }
}
