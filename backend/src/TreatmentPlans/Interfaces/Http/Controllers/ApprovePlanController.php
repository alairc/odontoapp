<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\ApprovePlan;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ApprovalRequest;

/** POST /api/v1/treatment-plans/{plan}/approval: approves the budget with its installments (RN-PLA-021). */
final readonly class ApprovePlanController
{
    public function __construct(
        private ApprovePlan $approvePlan,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ApprovalRequest $input, string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->approvePlan->handle($this->actor->get(), new Uuid($plan), $input->approval())]);
    }
}
