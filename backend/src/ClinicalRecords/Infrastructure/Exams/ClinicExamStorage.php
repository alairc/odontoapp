<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Exams;

use OdontoApp\ClinicalRecords\Contracts\ExamStorage;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuotas;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageUsage;

/** The same use and quota an upload is checked against. */
final readonly class ClinicExamStorage implements ExamStorage
{
    public function __construct(
        private ExamStorageUsage $usage,
        private ExamStorageQuotas $quotas,
    ) {}

    public function usedBytes(): int
    {
        return $this->usage->usedBytes();
    }

    public function limitBytes(): ?int
    {
        return $this->quotas->current()->limitBytes;
    }
}
