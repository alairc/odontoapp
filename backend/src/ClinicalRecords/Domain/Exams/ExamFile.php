<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use DateTimeImmutable;
use OdontoApp\ClinicalRecords\Domain\ValueObject\FileName;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\StorageKey;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A result file of an exam request (RN-PRO-031): one of the accepted types,
 * up to 50 MB, kept as sent (RN-PRO-032) in private storage (RN-PRO-030).
 * Removing it is logical and audited; the object stays for the legal period
 * and keeps counting in the clinic's quota (RN-PRO-033, RN-ASS-009).
 */
final class ExamFile extends AggregateRoot
{
    /** 50 MB per file (RN-PRO-031). */
    public const int MAX_BYTES = 52_428_800;

    /** Where the objects live in the clinic's storage (ADR-0017 §5). */
    public const string STORAGE_AREA = 'clinical-records/exam-files';

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $requestId,
        private readonly Uuid $patientId,
        private readonly ExamFileType $type,
        private readonly FileName $name,
        private readonly int $sizeBytes,
        private readonly Uuid $uploadedBy,
        private readonly DateTimeImmutable $uploadedAt,
        private ?Uuid $removedBy,
        private ?DateTimeImmutable $removedAt,
    ) {}

    /**
     * @throws DomainException EXAM_FILE_EMPTY or EXAM_FILE_TOO_LARGE
     */
    public static function upload(Uuid $id, Uuid $clinicId, Uuid $requestId, Uuid $patientId, ExamFileType $type, FileName $name, int $sizeBytes, Uuid $by, DateTimeImmutable $at): self
    {
        self::assertSize($sizeBytes);

        return new self($id, $clinicId, $requestId, $patientId, $type, $name, $sizeBytes, $by, $at, null, null);
    }

    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $requestId,
        Uuid $patientId,
        ExamFileType $type,
        FileName $name,
        int $sizeBytes,
        Uuid $uploadedBy,
        DateTimeImmutable $uploadedAt,
        ?Uuid $removedBy,
        ?DateTimeImmutable $removedAt,
        int $version,
    ): self {
        $file = new self($id, $clinicId, $requestId, $patientId, $type, $name, $sizeBytes, $uploadedBy, $uploadedAt, $removedBy, $removedAt);
        $file->restoreVersion($version);

        return $file;
    }

    /**
     * @throws DomainException EXAM_FILE_EMPTY or EXAM_FILE_TOO_LARGE
     */
    public static function assertSize(int $sizeBytes): void
    {
        if ($sizeBytes < 1) {
            throw DomainException::businessRule('EXAM_FILE_EMPTY', 'O arquivo está vazio.');
        }

        if ($sizeBytes > self::MAX_BYTES) {
            throw DomainException::businessRule('EXAM_FILE_TOO_LARGE', 'O arquivo pode ter no máximo 50 MB.');
        }
    }

    /** Logical removal (RN-PRO-033): the object is kept. */
    public function remove(Uuid $by, DateTimeImmutable $at): void
    {
        $this->removedBy = $by;
        $this->removedAt = $at;
    }

    public function storageKey(): StorageKey
    {
        return new StorageKey($this->clinicId, self::STORAGE_AREA, $this->id);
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

    public function requestId(): Uuid
    {
        return $this->requestId;
    }

    public function patientId(): Uuid
    {
        return $this->patientId;
    }

    public function type(): ExamFileType
    {
        return $this->type;
    }

    public function name(): FileName
    {
        return $this->name;
    }

    public function sizeBytes(): int
    {
        return $this->sizeBytes;
    }

    public function uploadedBy(): Uuid
    {
        return $this->uploadedBy;
    }

    public function uploadedAt(): DateTimeImmutable
    {
        return $this->uploadedAt;
    }

    public function removedBy(): ?Uuid
    {
        return $this->removedBy;
    }

    public function removedAt(): ?DateTimeImmutable
    {
        return $this->removedAt;
    }
}
