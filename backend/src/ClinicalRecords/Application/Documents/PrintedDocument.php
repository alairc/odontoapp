<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents;

/** A PDF made now, never stored (ADR-0008 §4), with the name it is downloaded with. */
final readonly class PrintedDocument
{
    public function __construct(
        public string $bytes,
        public string $fileName,
    ) {}
}
