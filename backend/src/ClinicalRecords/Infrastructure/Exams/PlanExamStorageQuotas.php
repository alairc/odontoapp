<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Exams;

use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuota;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuotas;
use OdontoApp\Subscriptions\Contracts\Limits\ClinicLimits;

/** The quota of the plan the clinic hired; without a plan, the one of the system setting (D-072, D-094). */
final readonly class PlanExamStorageQuotas implements ExamStorageQuotas
{
    public function __construct(
        private ClinicLimits $limits,
        private int $defaultBytes,
    ) {}

    public function current(): ExamStorageQuota
    {
        $limits = $this->limits->current();

        return $limits === null
            ? new ExamStorageQuota($this->defaultBytes)
            : ExamStorageQuota::ofGigabytes($limits->maxExamStorageGb);
    }
}
