<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An exam of a request: the catalog exam and its name as it was when the
 * request was made (RN-PRO-021). Renaming the catalog exam later does not
 * change the request.
 */
final readonly class RequestedExam
{
    public function __construct(
        public Uuid $examId,
        public CatalogName $name,
    ) {}
}
