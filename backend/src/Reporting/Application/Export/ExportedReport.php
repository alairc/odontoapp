<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

/** A report as a file, made now and never stored, with the name it is downloaded with. */
final readonly class ExportedReport
{
    public function __construct(
        public string $bytes,
        public string $fileName,
        public bool $csv,
    ) {}
}
