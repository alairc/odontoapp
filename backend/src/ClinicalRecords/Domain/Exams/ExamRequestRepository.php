<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The exam requests of the current clinic (RN-PRO-021). Removed ones are never found. */
interface ExamRequestRepository
{
    /**
     * @throws DomainException EXAM_REQUEST_NOT_FOUND (404), also for a removed request
     */
    public function get(Uuid $id): ExamRequest;

    /**
     * The request, its row held until the transaction ends: uploads and
     * removals of its files count one at a time.
     *
     * @throws DomainException EXAM_REQUEST_NOT_FOUND (404), also for a removed request
     */
    public function getForUpdate(Uuid $id): ExamRequest;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function save(ExamRequest $request): void;

    /**
     * The requests of a patient that were not removed, newest day first.
     *
     * @return list<ExamRequest>
     */
    public function ofPatient(Uuid $patientId): array;
}
