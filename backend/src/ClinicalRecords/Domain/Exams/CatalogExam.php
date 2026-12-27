<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An exam of the catalog, inside its group (RN-PRO-020). Inactive, it leaves
 * the new requests and stays in the old ones; it is never deleted (D-082).
 */
final readonly class CatalogExam
{
    public function __construct(
        public Uuid $id,
        public CatalogName $name,
        public bool $active,
    ) {}
}
