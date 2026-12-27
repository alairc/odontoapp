<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain;

use DateTimeImmutable;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ClinicalText;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What an evolution or addendum said before one correction (RN-PRO-004): the
 * text and date replaced, who replaced them, when and why. Number 1 is the
 * text as first recorded. Versions are never changed (ADR-0010).
 */
final readonly class NoteVersion
{
    public function __construct(
        public int $number,
        public ClinicalText $text,
        public ?AttendanceDate $attendedOn,
        public Uuid $replacedBy,
        public DateTimeImmutable $replacedAt,
        public ChangeReason $reason,
    ) {}
}
