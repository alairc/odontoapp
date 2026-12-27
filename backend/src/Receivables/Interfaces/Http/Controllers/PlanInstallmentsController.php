<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Receivables\Application\Accounts\ShowPlanInstallments;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/treatment-plans/{plan}/installments: the installments of an approved plan (RN-PLA-005). */
final readonly class PlanInstallmentsController
{
    public function __construct(
        private ShowPlanInstallments $showPlanInstallments,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->showPlanInstallments->handle($this->actor->get(), new Uuid($plan))]);
    }
}
