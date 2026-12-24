<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use Illuminate\Support\Facades\DB;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequest;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequestRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\RequestedExam;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\ClinicalRecords\Domain\ValueObject\RequestDate;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Exam requests stored straight through the repository, for fixtures (saved once: version 1). */
final class ExamRequestInput
{
    /** A request of today with one exam of a new catalog group, by the requester. */
    public static function stored(Uuid $clinicId, Uuid $patientId, Uuid $requesterId): Uuid
    {
        $clock = app(Clock::class);
        $catalog = ExamCatalogInput::stored($clinicId, 'Radiografias '.bin2hex(random_bytes(3)), ['Radiografia panorâmica' => true]);
        $id = Uuid::generate($clock);
        $today = $clock->today()->format('Y-m-d');
        $exam = new RequestedExam($catalog['exams']['Radiografia panorâmica'], CatalogName::exam('Radiografia panorâmica'));

        InTenant::run($clinicId, static fn () => app(ExamRequestRepository::class)->save(
            ExamRequest::request($id, $clinicId, $patientId, $requesterId, new RequestDate($today, $today), [$exam], null, $requesterId, $clock->now()),
        ));

        return $id;
    }

    /**
     * Gives the request result files, as the files of step 4 will (the
     * version does not change).
     */
    public static function withResults(Uuid $clinicId, Uuid $requestId, int $files = 1): void
    {
        InTenant::run($clinicId, static fn () => DB::table('clinical.exam_requests')->where('request_id', $requestId->value)->update(['result_files' => $files]));
    }
}
