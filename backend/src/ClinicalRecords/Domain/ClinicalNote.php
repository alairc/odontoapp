<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain;

use DateInterval;
use DateTimeImmutable;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AppointmentLink;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ClinicalText;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * An evolution of a patient (RN-PRO-001), or an addendum to one (RN-PRO-007).
 *
 * An evolution has the day of the visit, not in the future; an addendum has no
 * such day: it is dated by when it was recorded, and hangs under the evolution
 * it complements. Both have a text of up to 5,000 characters (RN-PRO-002) and
 * an author. Only the author corrects, and only for 24 hours after recording;
 * each correction keeps what was replaced as a version (RN-PRO-004). Nothing is
 * deleted: the author or the titular annuls it with a reason, and it stays
 * visible as annulled (RN-PRO-005, ADR-0010). An evolution may be linked to
 * the appointment it came from (RN-PRO-006); the link does not change.
 */
final class ClinicalNote extends AggregateRoot
{
    /** The correction window, counted from the recording (RN-PRO-004). */
    private const string EDIT_WINDOW = 'PT24H';

    /**
     * @param  list<NoteVersion>  $versions
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private readonly Uuid $patientId,
        private readonly ?Uuid $addendumOf,
        private readonly Uuid $authorId,
        private ?AttendanceDate $attendedOn,
        private ClinicalText $text,
        private readonly DateTimeImmutable $recordedAt,
        private array $versions,
        private int $storedVersions,
        private ?Uuid $annulledBy,
        private ?DateTimeImmutable $annulledAt,
        private ?ChangeReason $annulReason,
        private readonly ?AppointmentLink $appointment,
    ) {}

    /** A new evolution by its author (RN-PRO-001), linked or not to its appointment (RN-PRO-006). */
    public static function record(Uuid $id, Uuid $clinicId, Uuid $patientId, Uuid $authorId, AttendanceDate $attendedOn, ClinicalText $text, DateTimeImmutable $at, ?AppointmentLink $appointment = null): self
    {
        return new self($id, $clinicId, $patientId, null, $authorId, $attendedOn, $text, $at, [], 0, null, null, null, $appointment);
    }

    /**
     * A new addendum under this evolution, at any time and by any author
     * (RN-PRO-007).
     *
     * @throws DomainException CLINICAL_NOTE_IS_ADDENDUM or CLINICAL_NOTE_ANNULLED
     */
    public function addendum(Uuid $id, Uuid $authorId, ClinicalText $text, DateTimeImmutable $at): self
    {
        if ($this->addendumOf !== null) {
            throw DomainException::businessRule('CLINICAL_NOTE_IS_ADDENDUM', 'O adendo vai na evolução, não em outro adendo.');
        }

        $this->assertNotAnnulled();

        return new self($id, $this->clinicId, $this->patientId, $this->id, $authorId, null, $text, $at, [], 0, null, null, null, null);
    }

    /**
     * @param  list<NoteVersion>  $versions
     */
    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $patientId,
        ?Uuid $addendumOf,
        Uuid $authorId,
        ?AttendanceDate $attendedOn,
        ClinicalText $text,
        DateTimeImmutable $recordedAt,
        array $versions,
        ?Uuid $annulledBy,
        ?DateTimeImmutable $annulledAt,
        ?ChangeReason $annulReason,
        ?AppointmentLink $appointment,
        int $version,
    ): self {
        $note = new self($id, $clinicId, $patientId, $addendumOf, $authorId, $attendedOn, $text, $recordedAt, $versions, count($versions), $annulledBy, $annulledAt, $annulReason, $appointment);
        $note->restoreVersion($version);

        return $note;
    }

    /**
     * Corrects the text (and, for an evolution, the day), keeping what it
     * replaces as a version (RN-PRO-004).
     *
     * @param  AttendanceDate|null  $attendedOn  the new day of an evolution; ignored for an addendum
     *
     * @throws DomainException CLINICAL_NOTE_EDIT_NOT_ALLOWED (403), CLINICAL_NOTE_ANNULLED or CLINICAL_NOTE_LOCKED
     */
    public function correct(Uuid $by, ClinicalText $text, ?AttendanceDate $attendedOn, ChangeReason $reason, DateTimeImmutable $at): void
    {
        if (! $by->equals($this->authorId)) {
            throw DomainException::notAllowed('CLINICAL_NOTE_EDIT_NOT_ALLOWED', 'Só quem registrou pode corrigir. Registre um adendo.');
        }

        $this->assertNotAnnulled();

        if (! $this->isEditableAt($at)) {
            throw DomainException::businessRule('CLINICAL_NOTE_LOCKED', 'Passaram 24 horas do registro: não dá mais para corrigir. Registre um adendo.');
        }

        $this->versions[] = new NoteVersion(count($this->versions) + 1, $this->text, $this->attendedOn, $by, $at, $reason);
        $this->text = $text;

        if ($this->addendumOf === null && $attendedOn !== null) {
            $this->attendedOn = $attendedOn;
        }
    }

    /**
     * Annuls it with a reason, at any time, by the author or the titular
     * (RN-PRO-005). It stays visible as annulled.
     *
     * @throws DomainException CLINICAL_NOTE_ANNUL_NOT_ALLOWED (403) or CLINICAL_NOTE_ANNULLED
     */
    public function annul(Uuid $by, bool $byTitular, ChangeReason $reason, DateTimeImmutable $at): void
    {
        if (! $byTitular && ! $by->equals($this->authorId)) {
            throw DomainException::notAllowed('CLINICAL_NOTE_ANNUL_NOT_ALLOWED', 'Só quem registrou ou o titular da conta pode anular.');
        }

        $this->assertNotAnnulled();

        $this->annulledBy = $by;
        $this->annulledAt = $at;
        $this->annulReason = $reason;
    }

    /** Within 24 hours of the recording (RN-PRO-004); after that, only an addendum (RN-PRO-007). */
    public function isEditableAt(DateTimeImmutable $at): bool
    {
        return $at < $this->recordedAt->add(new DateInterval(self::EDIT_WINDOW));
    }

    public function isAnnulled(): bool
    {
        return $this->annulledAt !== null;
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

    public function addendumOf(): ?Uuid
    {
        return $this->addendumOf;
    }

    public function authorId(): Uuid
    {
        return $this->authorId;
    }

    public function attendedOn(): ?AttendanceDate
    {
        return $this->attendedOn;
    }

    public function text(): ClinicalText
    {
        return $this->text;
    }

    public function recordedAt(): DateTimeImmutable
    {
        return $this->recordedAt;
    }

    /** @return list<NoteVersion> oldest first */
    public function versions(): array
    {
        return $this->versions;
    }

    /** @return list<NoteVersion> the versions not yet stored */
    public function newVersions(): array
    {
        return array_slice($this->versions, $this->storedVersions);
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

    public function appointment(): ?AppointmentLink
    {
        return $this->appointment;
    }

    /** Called by the repository once the new versions are stored. */
    public function markVersionsStored(): void
    {
        $this->storedVersions = count($this->versions);
    }

    private function assertNotAnnulled(): void
    {
        if ($this->isAnnulled()) {
            throw DomainException::businessRule('CLINICAL_NOTE_ANNULLED', 'Esta evolução foi anulada.');
        }
    }
}
