<?php

declare(strict_types=1);

namespace Tests\Support\Isolation\Fixtures;

use OdontoApp\Shared\Application\Storage\SignedLinks;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ShowInvoices\IssueFiscalNoteLink;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalFileKind;

/** subscription/invoices/{invoice}/fiscal-note/{kind}/content: with a valid link (sent in the body, read like the query). */
final class FiscalNoteContentFixture extends FiscalNoteFixture
{
    protected function payload(Uuid $invoiceId): array
    {
        $link = app(SignedLinks::class)->sign(IssueFiscalNoteLink::resource($invoiceId, FiscalFileKind::Pdf));

        return ['expires' => (string) $link->expires, 'signature' => $link->signature];
    }
}
