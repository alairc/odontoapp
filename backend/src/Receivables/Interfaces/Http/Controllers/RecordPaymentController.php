<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Receivables\Application\Payments\RecordPayment;
use OdontoApp\Receivables\Interfaces\Http\Requests\PaymentRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/treatment-plans/{plan}/installments/{installment}/payments: records a payment (RN-FIN-010). */
final readonly class RecordPaymentController
{
    public function __construct(
        private RecordPayment $recordPayment,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PaymentRequest $input, string $plan, string $installment): JsonResponse
    {
        return new JsonResponse(['data' => $this->recordPayment->handle($this->actor->get(), new Uuid($plan), new Uuid($installment), $input->payment())], 201);
    }
}
