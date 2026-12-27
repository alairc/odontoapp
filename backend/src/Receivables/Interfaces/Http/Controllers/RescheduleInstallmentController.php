<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Receivables\Application\Payments\RescheduleInstallment;
use OdontoApp\Receivables\Interfaces\Http\Requests\RescheduleRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PATCH /api/v1/treatment-plans/{plan}/installments/{installment}: due date and method of an installment not paid (RN-FIN-007). */
final readonly class RescheduleInstallmentController
{
    public function __construct(
        private RescheduleInstallment $rescheduleInstallment,
        private CurrentActor $actor,
    ) {}

    public function __invoke(RescheduleRequest $input, string $plan, string $installment): JsonResponse
    {
        return new JsonResponse(['data' => $this->rescheduleInstallment->handle($this->actor->get(), new Uuid($plan), new Uuid($installment), $input->change())]);
    }
}
