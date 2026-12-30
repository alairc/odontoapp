<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Application\ShowInvoices;

/** The bytes of a file of a fiscal note, to be streamed by the edge. */
final readonly class FiscalNoteDownload
{
    /**
     * @param  resource  $contents
     */
    public function __construct(
        public mixed $contents,
        public string $mediaType,
        public string $name,
    ) {}
}
