<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Invoice\FiscalFileKind;

/** The invoices the application shows to the clinic of the TenantContext, read only. */
interface ClinicInvoices
{
    /** @return list<ClinicInvoice> the newest first */
    public function all(): array;

    /** @return array{file: Uuid, note: string}|null null when the invoice does not exist here or has no such file */
    public function fiscalFile(Uuid $invoiceId, FiscalFileKind $kind): ?array;
}
