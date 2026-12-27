<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Notes;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\ClinicalRecords\Domain\ClinicalNote;
use OdontoApp\ClinicalRecords\Domain\NoteVersion;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;

/**
 * An evolution or addendum as the API shows it: author by name, the versions
 * it had (RN-PRO-004), whether it is annulled (RN-PRO-005), and what the user
 * asking may still do with it. An evolution carries its addenda (RN-PRO-007).
 * Instants are shown on the clinic's clock, the time zone of `now`.
 *
 * @phpstan-type NoteVersionData array{number: int, date: string|null, text: string, replaced_by: string, replaced_by_name: string|null, replaced_at: string, reason: string}
 * @phpstan-type ClinicalNoteData array{
 *     id: string,
 *     patient_id: string,
 *     kind: 'evolution'|'addendum',
 *     addendum_of: string|null,
 *     appointment: array{id: string, starts_at: string}|null,
 *     date: string|null,
 *     text: string,
 *     author_id: string,
 *     author_name: string|null,
 *     recorded_at: string,
 *     editable_until: string,
 *     corrected: bool,
 *     versions: list<NoteVersionData>,
 *     annulled: array{by: string, by_name: string|null, at: string, reason: string}|null,
 *     may_correct: bool,
 *     may_annul: bool,
 *     may_add_addendum: bool,
 *     version: int,
 *     addenda?: list<mixed>,
 * }
 */
final class ClinicalNoteView
{
    /**
     * @param  array<string, string>  $names  user id => name
     * @return ClinicalNoteData
     */
    public static function of(ClinicalNote $note, array $names, Actor $actor, DateTimeImmutable $now): array
    {
        $annulled = $note->isAnnulled();
        $author = $note->authorId()->equals($actor->userId);
        $annulledBy = $note->annulledBy();
        $annulledAt = $note->annulledAt();
        $annulReason = $note->annulReason();
        $appointment = $note->appointment();
        $local = static fn (DateTimeImmutable $instant): string => $instant->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM);

        return [
            'id' => $note->id()->value,
            'patient_id' => $note->patientId()->value,
            'kind' => $note->addendumOf() === null ? 'evolution' : 'addendum',
            'addendum_of' => $note->addendumOf()?->value,
            'appointment' => $appointment === null ? null : ['id' => $appointment->appointmentId->value, 'starts_at' => $local($appointment->startsAt)],
            'date' => $note->attendedOn()?->value,
            'text' => $note->text()->value,
            'author_id' => $note->authorId()->value,
            'author_name' => $names[$note->authorId()->value] ?? null,
            'recorded_at' => $local($note->recordedAt()),
            'editable_until' => $local($note->recordedAt()->modify('+24 hours')),
            'corrected' => $note->versions() !== [],
            'versions' => array_map(static fn (NoteVersion $version): array => [
                'number' => $version->number,
                'date' => $version->attendedOn?->value,
                'text' => $version->text->value,
                'replaced_by' => $version->replacedBy->value,
                'replaced_by_name' => $names[$version->replacedBy->value] ?? null,
                'replaced_at' => $local($version->replacedAt),
                'reason' => $version->reason->value,
            ], $note->versions()),
            'annulled' => $annulledBy === null || $annulledAt === null || $annulReason === null ? null : [
                'by' => $annulledBy->value,
                'by_name' => $names[$annulledBy->value] ?? null,
                'at' => $local($annulledAt),
                'reason' => $annulReason->value,
            ],
            'may_correct' => ! $annulled && $author && $note->isEditableAt($now),
            'may_annul' => ! $annulled && ($author || $actor->titular),
            'may_add_addendum' => ! $annulled && $note->addendumOf() === null,
            'version' => $note->version(),
        ];
    }

    /**
     * Every user a list of notes names: authors, correctors and who annulled.
     *
     * @param  list<ClinicalNote>  $notes
     * @return list<string>
     */
    public static function userIdsOf(array $notes): array
    {
        $ids = [];

        foreach ($notes as $note) {
            $ids[$note->authorId()->value] = true;

            foreach ($note->versions() as $version) {
                $ids[$version->replacedBy->value] = true;
            }

            if ($note->annulledBy() !== null) {
                $ids[$note->annulledBy()->value] = true;
            }
        }

        return array_map(strval(...), array_keys($ids));
    }
}
