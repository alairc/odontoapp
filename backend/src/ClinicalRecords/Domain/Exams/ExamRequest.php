<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use DateTimeImmutable;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestNote;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An exam request for a patient (RN-PRO-021, D-074): the requesting
 * Professional, the day (not in the future), the exams (at least one, each
 * with its name as it was) and an optional note. It is never edited (D-082).
 * Without results it is removed (logically, no reason); with results it is
 * only annulled, with a reason, and stays visible as annulled (RN-PRO-023).
 */
final class ExamRequest extends AggregateRoot
{
    /** The most exams one request carries (T-209). */
    public const int MAX_EXAMS = 50;

    /**
     * @param  list<RequestedExam>  $exams
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private readonly Uuid $requesterId,
        private readonly RequestDate $requestedOn,
        private readonly array $exams,
        private readonly ?RequestNote $note,
        private readonly Uuid $recordedBy,
        private readonly DateTimeImmutable $recordedAt,
        private int $resultFiles,
        private ?Uuid $removedBy,
        private ?DateTimeImmutable $removedAt,
        private ?Uuid $annulledBy,
        private ?DateTimeImmutable $annulledAt,
        private ?ChangeReason $annulReason,
    ) {}

    /**
     * A new request, recorded by a user of the clinic for a requesting
     * Professional (D-074).
     *
     * @param  list<RequestedExam>  $exams
     *
     * @throws DomainException EXAM_REQUEST_EXAMS_REQUIRED, EXAM_REQUEST_EXAMS_LIMIT or EXAM_REQUEST_EXAM_REPEATED
     */
    public static function request(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        Uuid $requesterId,
        RequestDate $requestedOn,
        array $exams,
        ?RequestNote $note,
        Uuid $recordedBy,
        DateTimeImmutable $at,
    ): self {
        return new self($id, $clinicId, $patientId, $requesterId, $requestedOn, self::checkExams($exams), $note, $recordedBy, $at, 0, null, null, null, null, null);
    }

    /**
     * @param  list<RequestedExam>  $exams
     */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        Uuid $requesterId,
        RequestDate $requestedOn,
        array $exams,
        ?RequestNote $note,
        Uuid $recordedBy,
        DateTimeImmutable $recordedAt,
        int $resultFiles,
        ?Uuid $removedBy,
        ?DateTimeImmutable $removedAt,
        ?Uuid $annulledBy,
        ?DateTimeImmutable $annulledAt,
        ?ChangeReason $annulReason,
        int $version,
    ): self {
        $request = new self($id, $clinicId, $patientId, $requesterId, $requestedOn, $exams, $note, $recordedBy, $recordedAt, $resultFiles, $removedBy, $removedAt, $annulledBy, $annulledAt, $annulReason);
        $request->restoreVersion($version);

        return $request;
    }

    /**
     * The exams of a request: at least one, at most MAX_EXAMS, none twice.
     *
     * @param  list<RequestedExam>  $exams
     * @return list<RequestedExam>
     *
     * @throws DomainException EXAM_REQUEST_EXAMS_REQUIRED, EXAM_REQUEST_EXAMS_LIMIT or EXAM_REQUEST_EXAM_REPEATED
     */
    public static function checkExams(array $exams): array
    {
        if ($exams === []) {
            throw DomainException::businessRule('EXAM_REQUEST_EXAMS_REQUIRED', 'Marque pelo menos um exame.');
        }

        if (count($exams) > self::MAX_EXAMS) {
            throw DomainException::businessRule('EXAM_REQUEST_EXAMS_LIMIT', 'Uma solicitação pode ter no máximo 50 exames.');
        }

        $seen = [];

        foreach ($exams as $exam) {
            if (isset($seen[$exam->examId->value])) {
                throw DomainException::businessRule('EXAM_REQUEST_EXAM_REPEATED', 'Cada exame entra uma vez só na solicitação.');
            }

            $seen[$exam->examId->value] = true;
        }

        return $exams;
    }

    /**
     * Removes a request without results, without a reason (D-082). It leaves
     * the patient's record; the audit keeps who removed it.
     *
     * @throws DomainException VERSION_CONFLICT, EXAM_REQUEST_ANNULLED or EXAM_REQUEST_HAS_RESULTS
     */
    public function remove(int $seenVersion, Uuid $by, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertNotAnnulled();

        if ($this->hasResults()) {
            throw DomainException::businessRule('EXAM_REQUEST_HAS_RESULTS', 'A solicitação já tem resultado: anule-a, informando o motivo.');
        }

        $this->removedBy = $by;
        $this->removedAt = $at;
    }

    /**
     * Annuls a request with results, with a reason (RN-PRO-023). It stays
     * visible as annulled, with its files.
     *
     * @throws DomainException VERSION_CONFLICT, EXAM_REQUEST_ANNULLED or EXAM_REQUEST_WITHOUT_RESULTS
     */
    public function annul(int $seenVersion, Uuid $by, ChangeReason $reason, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->assertNotAnnulled();

        if (! $this->hasResults()) {
            throw DomainException::businessRule('EXAM_REQUEST_WITHOUT_RESULTS', 'A solicitação não tem resultado: exclua-a.');
        }

        $this->annulledBy = $by;
        $this->annulledAt = $at;
        $this->annulReason = $reason;
    }

    /**
     * A result file arrived (RN-PRO-031). An annulled request takes no file (D-082).
     *
     * @throws DomainException EXAM_REQUEST_ANNULLED
     */
    public function attachResult(): void
    {
        $this->assertNotAnnulled();
        $this->resultFiles++;
    }

    /**
     * A result file was removed (RN-PRO-033). The files of an annulled
     * request stay as they were (T-210).
     *
     * @throws DomainException EXAM_REQUEST_ANNULLED
     */
    public function detachResult(): void
    {
        $this->assertNotAnnulled();
        $this->resultFiles = max(0, $this->resultFiles - 1);
    }

    /**
     * An annulled request does not print (RN-PRO-022).
     *
     * @throws DomainException EXAM_REQUEST_ANNULLED
     */
    public function assertPrintable(): void
    {
        $this->assertNotAnnulled();
    }

    public function hasResults(): bool
    {
        return $this->resultFiles > 0;
    }

    public function isAnnulled(): bool
    {
        return $this->annulledAt !== null;
    }

    public function isRemoved(): bool
    {
        return $this->removedAt !== null;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function patientId(): Uuid
    {
        return $this->patientId;
    }

    public function requesterId(): Uuid
    {
        return $this->requesterId;
    }

    public function requestedOn(): RequestDate
    {
        return $this->requestedOn;
    }

    /** @return list<RequestedExam> in the order they were marked */
    public function exams(): array
    {
        return $this->exams;
    }

    public function note(): ?RequestNote
    {
        return $this->note;
    }

    public function recordedBy(): Uuid
    {
        return $this->recordedBy;
    }

    public function recordedAt(): DateTimeImmutable
    {
        return $this->recordedAt;
    }

    /** How many result files the request has and were not removed. */
    public function resultFiles(): int
    {
        return $this->resultFiles;
    }

    public function removedBy(): ?Uuid
    {
        return $this->removedBy;
    }

    public function removedAt(): ?DateTimeImmutable
    {
        return $this->removedAt;
    }

    public function annulledBy(): ?Uuid
    {
        return $this->annulledBy;
    }

    public function annulledAt(): ?DateTimeImmutable
    {
        return $this->annulledAt;
    }

    public function annulReason(): ?ChangeReason
    {
        return $this->annulReason;
    }

    /**
     * @throws DomainException EXAM_REQUEST_ANNULLED
     */
    private function assertNotAnnulled(): void
    {
        if ($this->isAnnulled()) {
            throw DomainException::businessRule('EXAM_REQUEST_ANNULLED', 'Esta solicitação foi anulada.');
        }
    }
}
