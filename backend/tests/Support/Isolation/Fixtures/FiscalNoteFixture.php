<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Isolation\CrossTenantCall;
use Tests\Support\Isolation\CrossTenantFixture;
use Tests\Support\Subscriptions\InvoiceInput;

/** subscription/invoices/{invoice}/fiscal-note/{kind}/link: the PDF of the note of an invoice of today. */
class FiscalNoteFixture implements CrossTenantFixture
{
    public function create(Uuid $clinicId, Uuid $titular): CrossTenantCall
    {
        $invoice = InvoiceInput::billedToday($clinicId);
        InvoiceInput::withFiscalNote($invoice, $invoice->issuedOn->format('Y-m-d'));

        return new CrossTenantCall(['invoice' => $invoice->invoiceId->value, 'kind' => 'pdf'], $this->payload($invoice->invoiceId));
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(Uuid $invoiceId): array
    {
        return [];
    }
}
