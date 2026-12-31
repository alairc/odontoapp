<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An invoice as the backoffice sees it (RN-ASS-051, RN-BKO-029). The days are
 * midnight UTC.
 *
 * @phpstan-type BilledTo array{type: string, legalName: string, document: string, municipalRegistration: ?string, address: array{cep: string, street: string, number: string, complement: ?string, district: string, city: string, state: string}, email: string}
 */
final readonly class InvoiceRecord
{
    public const string OPEN = 'open';

    public const string IN_GRACE = 'in_grace';

    public const string DELINQUENT = 'delinquent';

    public const string PAID = 'paid';

    public const string CANCELLED = 'cancelled';

    /**
     * @param  string  $state  one of the constants, from the dates (RN-ASS-060, RN-ASS-061)
     * @param  DateTimeImmutable  $graceEndsOn  the last day before the account is blocked
     * @param  bool  $graceIsOver  an open invoice in these dates blocks the account, so a reversal does it at once (RN-ASS-054)
     * @param  BilledTo  $billedTo  the fiscal data on the day of the issue (RN-ASS-028)
     */
    public function __construct(
        public Uuid $invoiceId,
        public Uuid $clinicId,
        public int $number,
        public string $state,
        public string $planName,
        public int $planVersion,
        public DateTimeImmutable $periodStartsOn,
        public DateTimeImmutable $periodEndsOn,
        public int $priceCents,
        public int $discountCents,
        public ?string $discountReason,
        public DateTimeImmutable $issuedOn,
        public DateTimeImmutable $dueOn,
        public DateTimeImmutable $graceEndsOn,
        public bool $graceIsOver,
        public array $billedTo,
        public ?DateTimeImmutable $paidOn,
        public ?string $paymentMethod,
        public ?string $paymentNote,
        public ?DateTimeImmutable $cancelledOn,
        public ?string $cancellationReason,
        public ?string $fiscalNoteNumber,
        public ?DateTimeImmutable $fiscalNoteIssuedOn,
        public bool $hasFiscalPdf,
        public bool $hasFiscalXml,
    ) {}

    /** What the clinic owes, or paid: the price less the discount. */
    public function amountCents(): int
    {
        return $this->priceCents - $this->discountCents;
    }

    /** Whether it still waits for a payment. */
    public function isUnpaid(): bool
    {
        return $this->state !== self::PAID && $this->state !== self::CANCELLED;
    }
}
