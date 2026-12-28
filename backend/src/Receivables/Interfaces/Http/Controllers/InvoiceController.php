<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Receivables\Application\Payments\MarkInvoice;
use OdontoApp\Receivables\Interfaces\Http\Requests\InvoiceRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/treatment-plans/{plan}/installments/{installment}/invoice: the invoice mark (RN-FIN-012). */
final readonly class InvoiceController
{
    public function __construct(
        private MarkInvoice $markInvoice,
        private CurrentActor $actor,
    ) {}

    public function __invoke(InvoiceRequest $input, string $plan, string $installment): JsonResponse
    {
        return new JsonResponse(['data' => $this->markInvoice->handle($this->actor->get(), new Uuid($plan), new Uuid($installment), $input->issued())]);
    }
}
