<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Contracts\Accounts;

/** A file of a fiscal note as it was sent. */
final readonly class FiscalFileData
{
    /**
     * @param  resource  $contents  seekable stream, read from the start
     */
    public function __construct(
        public mixed $contents,
        public int $sizeBytes,
    ) {}
}
