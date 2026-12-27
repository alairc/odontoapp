<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

/** The bytes of a result file, to be streamed by the edge (ADR-0017 §3). */
final readonly class ExamFileDownload
{
    /**
     * @param  resource  $contents
     */
    public function __construct(
        public mixed $contents,
        public string $mediaType,
        public string $name,
        public int $sizeBytes,
        public bool $inline,
    ) {}
}
