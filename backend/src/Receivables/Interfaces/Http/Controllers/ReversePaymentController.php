<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Receivables\Application\Payments\ReversePayment;
use OdontoApp\Receivables\Interfaces\Http\Requests\ReversalRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/treatment-plans/{plan}/payments/{payment}/reversal: reverses a payment (RN-FIN-014). */
final readonly class ReversePaymentController
{
    public function __construct(
        private ReversePayment $reversePayment,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ReversalRequest $input, string $plan, string $payment): JsonResponse
    {
        return new JsonResponse(['data' => $this->reversePayment->handle($this->actor->get(), new Uuid($plan), new Uuid($payment), $input->reason())]);
    }
}
