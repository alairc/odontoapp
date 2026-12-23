<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use OdontoApp\ClinicalRecords\Domain\ClinicalNote;
use OdontoApp\ClinicalRecords\Domain\ClinicalNoteRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\AttendanceDate;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ClinicalText;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Evolutions stored straight through the repository, for fixtures (fictitious text). */
final class NoteInput
{
    public const string TEXT = 'Profilaxia e aplicação tópica de flúor. Orientada sobre fio dental.';

    /** An evolution of today by the author. */
    public static function stored(Uuid $clinicId, Uuid $patientId, Uuid $authorId, string $text = self::TEXT): Uuid
    {
        $clock = app(Clock::class);
        $id = Uuid::generate($clock);
        $today = $clock->today()->format('Y-m-d');

        InTenant::run($clinicId, static function () use ($clock, $clinicId, $patientId, $authorId, $text, $id, $today): void {
            app(ClinicalNoteRepository::class)->save(
                ClinicalNote::record($id, $clinicId, $patientId, $authorId, new AttendanceDate($today, $today), new ClinicalText($text), $clock->now()),
            );
        });

        return $id;
    }
}
