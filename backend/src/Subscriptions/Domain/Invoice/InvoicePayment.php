<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The payment of an invoice, as the operator recorded it (RN-ASS-053). */
final readonly class InvoicePayment
{
    /**
     * @param  DateTimeImmutable  $recordedOn  the day of the record in the clinic: from then on the account is free
     */
    public function __construct(
        public Uuid $id,
        public DateTimeImmutable $paidOn,
        public PaymentMethod $method,
        public Money $amount,
        public ?string $note,
        public DateTimeImmutable $recordedOn,
        public DateTimeImmutable $recordedAt,
    ) {}
}
