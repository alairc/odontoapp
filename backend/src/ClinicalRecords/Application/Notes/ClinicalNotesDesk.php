<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use OdontoApp\ClinicalRecords\Domain\ClinicalNote;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the evolution use cases share: the patient must be an active patient of
 * the clinic (another clinic's or a removed one answers 404, ADR-0004), and
 * the notes are shown with the names of the users they mention.
 *
 * @phpstan-import-type ClinicalNoteData from ClinicalNoteView
 */
final readonly class ClinicalNotesDesk
{
    public function __construct(
        private ClinicPatients $patients,
        private ClinicProfessionals $users,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException PATIENT_NOT_FOUND (404)
     */
    public function assertActivePatient(Uuid $patientId): void
    {
        if (! $this->patients->isActivePatient($patientId)) {
            throw DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.');
        }
    }

    /** Today in the clinic's time zone, "YYYY-MM-DD" (RN-PRO-001). */
    public function today(): string
    {
        return $this->clock->today()->format('Y-m-d');
    }

    /**
     * The evolutions, newest first, each with its addenda oldest first.
     *
     * @param  list<ClinicalNote>  $notes  evolutions first, then addenda, as the repository gives them
     * @return list<ClinicalNoteData>
     */
    public function timeline(array $notes, Actor $actor): array
    {
        $names = $this->namesOf($notes);
        $now = $this->clock->now();
        $addenda = [];

        foreach ($notes as $note) {
            $parent = $note->addendumOf();

            if ($parent !== null) {
                $addenda[$parent->value][] = ClinicalNoteView::of($note, $names, $actor, $now);
            }
        }

        $timeline = [];

        foreach ($notes as $note) {
            if ($note->addendumOf() === null) {
                $timeline[] = [...ClinicalNoteView::of($note, $names, $actor, $now), 'addenda' => $addenda[$note->id()->value] ?? []];
            }
        }

        return $timeline;
    }

    /**
     * @return ClinicalNoteData
     */
    public function view(ClinicalNote $note, Actor $actor): array
    {
        return ClinicalNoteView::of($note, $this->namesOf([$note]), $actor, $this->clock->now());
    }

    /**
     * @param  list<ClinicalNote>  $notes
     * @return array<string, string>
     */
    private function namesOf(array $notes): array
    {
        return $this->users->names(array_map(static fn (string $id): Uuid => new Uuid($id), ClinicalNoteView::userIdsOf($notes)));
    }
}
