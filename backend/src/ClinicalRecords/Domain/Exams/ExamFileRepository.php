<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The exam result files of the current clinic (RN-PRO-031). Removed ones are never found. */
interface ExamFileRepository
{
    /**
     * @throws DomainException EXAM_FILE_NOT_FOUND (404), also for a removed file
     */
    public function get(Uuid $id): ExamFile;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function save(ExamFile $file): void;

    /**
     * The files not removed of the given requests, oldest first.
     *
     * @param  list<Uuid>  $requestIds
     * @return array<string, list<ExamFile>> request id => files
     */
    public function ofRequests(array $requestIds): array;
}
