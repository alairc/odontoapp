<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Subscriptions\Application\ShowInvoices\ListInvoices;

/** GET /api/v1/subscription/invoices: the invoices of the clinic, the newest first (RN-ASS-062). */
final readonly class InvoicesController
{
    public function __construct(
        private ListInvoices $list,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->list->handle($this->actor->get())]);
    }
}
