<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface InvoiceRepository
{
    /** The next number of the platform (RN-ASS-051). */
    public function nextNumber(): int;

    /**
     * An invoice of the current clinic, its row locked until the end of the transaction.
     *
     * @throws DomainException INVOICE_NOT_FOUND
     */
    public function getForUpdate(Uuid $id): Invoice;

    /** @return list<Invoice> every invoice of the current clinic, by cycle */
    public function all(): array;

    /**
     * @throws DomainException VERSION_CONFLICT
     */
    public function save(Invoice $invoice): void;
}
