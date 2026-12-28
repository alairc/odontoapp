<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Receivables\Application\Receipts\PrintReceipt;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Interfaces\Http\PdfResponse;

/** GET /api/v1/treatment-plans/{plan}/payments/{payment}/receipt: the PDF receipt of a payment (RN-FIN-016). */
final readonly class ReceiptPdfController
{
    public function __construct(
        private PrintReceipt $printReceipt,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $plan, string $payment): Response
    {
        return PdfResponse::of($this->printReceipt->handle($this->actor->get(), new Uuid($plan), new Uuid($payment)));
    }
}
