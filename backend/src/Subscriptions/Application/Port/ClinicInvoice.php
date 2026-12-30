<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\Port;

use DateTimeImmutable;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;

/** An invoice as the clinic sees it. */
final readonly class ClinicInvoice
{
    /**
     * @param  list<string>  $fiscalFiles  the kinds attached: pdf, xml
     */
    public function __construct(
        public string $invoiceId,
        public int $number,
        public string $planName,
        public DateTimeImmutable $periodStartsOn,
        public DateTimeImmutable $periodEndsOn,
        public int $amountCents,
        public DateTimeImmutable $issuedOn,
        public DateTimeImmutable $dueOn,
        public InvoiceStatus $status,
        public ?DateTimeImmutable $paidOn,
        public ?string $fiscalNoteNumber,
        public ?DateTimeImmutable $fiscalNoteIssuedOn,
        public array $fiscalFiles,
    ) {}
}
