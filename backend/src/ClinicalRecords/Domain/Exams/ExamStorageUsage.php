<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The bytes of exam files the current clinic keeps (RN-PRO-034, RN-ASS-009):
 * every file uploaded, removed or not, until the purge after the legal period.
 */
interface ExamStorageUsage
{
    public function usedBytes(): int;

    /**
     * Adds the bytes to the use, holding the clinic's row until the
     * transaction ends, so that two uploads never pass the limit together.
     *
     * @throws DomainException PLAN_LIMIT_REACHED
     */
    public function reserve(ExamStorageQuota $quota, int $bytes): void;
}
