<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\ProposeInstallments;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ProposalRequest;

/** GET /api/v1/treatment-plans/{plan}/installment-proposal: the even installments to start the approval from (RN-FIN-001, RN-FIN-002). */
final readonly class InstallmentProposalController
{
    public function __construct(
        private ProposeInstallments $proposeInstallments,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ProposalRequest $input, string $plan): JsonResponse
    {
        return new JsonResponse(['data' => $this->proposeInstallments->handle($this->actor->get(), new Uuid($plan), $input->count(), $input->firstDueDate(), $input->paymentMethod())]);
    }
}
