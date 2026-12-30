<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** The NFS-e of an invoice as typed in the backoffice (RN-ASS-057). A file left null keeps the one there was. */
final readonly class FiscalNoteData
{
    /**
     * @param  string  $issuedOn  Y-m-d
     */
    public function __construct(
        public string $number,
        public string $issuedOn,
        public ?FiscalFileData $pdf = null,
        public ?FiscalFileData $xml = null,
    ) {}
}
