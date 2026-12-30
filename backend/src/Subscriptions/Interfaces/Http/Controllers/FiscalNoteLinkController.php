<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ShowInvoices\IssueFiscalNoteLink;

/** GET /api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/link: a 5-minute link to the PDF or XML (RN-ASS-057). */
final readonly class FiscalNoteLinkController
{
    public function __construct(
        private IssueFiscalNoteLink $issueLink,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $invoice, string $kind): JsonResponse
    {
        return new JsonResponse(['data' => $this->issueLink->handle($this->actor->get(), new Uuid($invoice), $kind)]);
    }
}
