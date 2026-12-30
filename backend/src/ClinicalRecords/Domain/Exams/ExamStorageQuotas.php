<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

/** Where the quota of the current clinic comes from (RN-ASS-009). */
interface ExamStorageQuotas
{
    public function current(): ExamStorageQuota;
}
