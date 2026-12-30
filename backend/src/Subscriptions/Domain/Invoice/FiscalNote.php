<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Domain\Invoice;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The NFS-e of an invoice, issued out of the system (RN-ASS-057): its number, its date and the files. */
final readonly class FiscalNote
{
    public const int NUMBER_MAX = 60;

    public function __construct(
        public FreeText $number,
        public DateTimeImmutable $issuedOn,
        public ?Uuid $pdf,
        public ?Uuid $xml,
    ) {}
}
