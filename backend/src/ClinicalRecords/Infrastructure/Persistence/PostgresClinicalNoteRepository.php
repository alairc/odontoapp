<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\ClinicalRecords\Domain\ClinicalNote;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Domain\NoteVersion;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AppointmentLink;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ClinicalText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * clinical.clinical_notes and their versions under RLS: a note of another
 * clinic is never found (ADR-0004). Rows are inserted or updated, never
 * deleted; versions are only inserted (ADR-0010).
 */
final readonly class PostgresClinicalNoteRepository implements ClinicalNoteRepository
{
    public const string TABLE = 'clinical.clinical_notes';

    public const string VERSIONS = 'clinical.clinical_note_versions';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): ClinicalNote
    {
        $row = $this->db->connection()->table(self::TABLE)->where('note_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('CLINICAL_NOTE_NOT_FOUND', 'Evolução não encontrada.');
        }

        return self::restore($row, $this->versionsOf([$id->value])[$id->value] ?? []);
    }

    public function save(ClinicalNote $note): void
    {
        $row = [
            'attended_on' => $note->attendedOn()?->value,
            'text' => $note->text()->value,
            'annulled_by' => $note->annulledBy()?->value,
            'annulled_at' => Timestamp::ofNullable($note->annulledAt()),
            'annul_reason' => $note->annulReason()?->value,
        ];

        if ($note->version() === 0) {
            $this->db->connection()->table(self::TABLE)->insert([
                ...$row,
                'note_id' => $note->id()->value,
                'clinic_id' => $note->clinicId()->value,
                'patient_id' => $note->patientId()->value,
                'addendum_of' => $note->addendumOf()?->value,
                'appointment_id' => $note->appointment()?->appointmentId->value,
                'appointment_starts_at' => Timestamp::ofNullable($note->appointment()?->startsAt),
                'author_id' => $note->authorId()->value,
                'recorded_at' => Timestamp::of($note->recordedAt()),
                'version' => 1,
            ]);
        } else {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('note_id', $note->id()->value)
                ->where('version', $note->version())
                ->update([...$row, 'version' => $note->version() + 1]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }
        }

        foreach ($note->newVersions() as $version) {
            $this->db->connection()->table(self::VERSIONS)->insert([
                'note_id' => $note->id()->value,
                'number' => $version->number,
                'clinic_id' => $note->clinicId()->value,
                'text' => $version->text->value,
                'attended_on' => $version->attendedOn?->value,
                'replaced_by' => $version->replacedBy->value,
                'replaced_at' => Timestamp::of($version->replacedAt),
                'reason' => $version->reason->value,
            ]);
        }

        $note->markVersionsStored();
        $note->markPersisted();
    }

    public function ofPatient(Uuid $patientId): array
    {
        $rows = $this->db->connection()->table(self::TABLE)
            ->where('patient_id', $patientId->value)
            ->orderByRaw('attended_on DESC NULLS LAST')
            ->orderByDesc('recorded_at')
            ->orderByDesc('note_id')
            ->get();

        $ids = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $ids[] = (string) $row->note_id;
        }

        $versions = $this->versionsOf($ids);
        $evolutions = [];
        $addenda = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $note = self::restore($row, $versions[(string) $row->note_id] ?? []);

            if ($note->addendumOf() === null) {
                $evolutions[] = $note;
            } else {
                $addenda[] = $note;
            }
        }

        usort($addenda, static fn (ClinicalNote $a, ClinicalNote $b): int => [$a->recordedAt(), $a->id()->value] <=> [$b->recordedAt(), $b->id()->value]);

        return [...$evolutions, ...$addenda];
    }

    /**
     * @param  list<string>  $noteIds
     * @return array<string, list<NoteVersion>> note id => versions, oldest first
     */
    private function versionsOf(array $noteIds): array
    {
        if ($noteIds === []) {
            return [];
        }

        $versions = [];
        $rows = $this->db->connection()->table(self::VERSIONS)
            ->whereIn('note_id', $noteIds)
            ->orderBy('note_id')
            ->orderBy('number')
            ->get();

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $versions[(string) $row->note_id][] = new NoteVersion(
                (int) $row->number,
                new ClinicalText((string) $row->text),
                $row->attended_on === null ? null : AttendanceDate::stored((string) $row->attended_on),
                new Uuid((string) $row->replaced_by),
                Timestamp::parse((string) $row->replaced_at),
                new ChangeReason((string) $row->reason),
            );
        }

        return $versions;
    }

    /**
     * @param  list<NoteVersion>  $versions
     */
    private static function restore(stdClass $row, array $versions): ClinicalNote
    {
        return ClinicalNote::restore(
            new Uuid((string) $row->note_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            $row->addendum_of === null ? null : new Uuid((string) $row->addendum_of),
            new Uuid((string) $row->author_id),
            $row->attended_on === null ? null : AttendanceDate::stored((string) $row->attended_on),
            new ClinicalText((string) $row->text),
            Timestamp::parse((string) $row->recorded_at),
            $versions,
            $row->annulled_by === null ? null : new Uuid((string) $row->annulled_by),
            $row->annulled_at === null ? null : Timestamp::parse((string) $row->annulled_at),
            $row->annul_reason === null ? null : new ChangeReason((string) $row->annul_reason),
            $row->appointment_id === null ? null : new AppointmentLink(new Uuid((string) $row->appointment_id), Timestamp::parse((string) $row->appointment_starts_at)),
            (int) $row->version,
        );
    }
}
