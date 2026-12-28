<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\CloseTreatment;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ClosureRequest;

/** POST /api/v1/treatment-plans/{plan}/closure: "Encerrar tratamento" (RN-PLA-027). */
final readonly class CloseTreatmentController
{
    public function __construct(
        private CloseTreatment $closeTreatment,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ClosureRequest $input, string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->closeTreatment->handle($this->actor->get(), new Uuid($plan), $input->version(), $input->reason())]);
    }
}
