<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamRequest;
use OdontoApp\ClinicalRecords\Domain\Exams\RequestedExam;

/**
 * An exam request as the API shows it: requester and recorder by name, the
 * exams with the names they had (RN-PRO-021), whether it is annulled
 * (RN-PRO-023) and whether it may still be removed (no results) or annulled
 * (with results, D-082). Instants are shown on the clinic's clock, the time
 * zone of `now`.
 *
 * @phpstan-type ExamRequestData array{
 *     id: string,
 *     patient_id: string,
 *     requester_id: string,
 *     requester_name: string|null,
 *     date: string,
 *     exams: list<array{id: string, name: string}>,
 *     note: string|null,
 *     recorded_by: string,
 *     recorded_by_name: string|null,
 *     recorded_at: string,
 *     result_files: int,
 *     annulled: array{by: string, by_name: string|null, at: string, reason: string}|null,
 *     may_remove: bool,
 *     may_annul: bool,
 *     version: int,
 * }
 */
final class ExamRequestView
{
    /**
     * @param  array<string, string>  $names  user id => name
     * @return ExamRequestData
     */
    public static function of(ExamRequest $request, array $names, DateTimeImmutable $now): array
    {
        $local = static fn (DateTimeImmutable $instant): string => $instant->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM);
        $annulledBy = $request->annulledBy();
        $annulledAt = $request->annulledAt();
        $annulReason = $request->annulReason();
        $open = ! $request->isAnnulled();

        return [
            'id' => $request->id()->value,
            'patient_id' => $request->patientId()->value,
            'requester_id' => $request->requesterId()->value,
            'requester_name' => $names[$request->requesterId()->value] ?? null,
            'date' => $request->requestedOn()->value,
            'exams' => array_map(static fn (RequestedExam $exam): array => ['id' => $exam->examId->value, 'name' => $exam->name->value], $request->exams()),
            'note' => $request->note()?->value,
            'recorded_by' => $request->recordedBy()->value,
            'recorded_by_name' => $names[$request->recordedBy()->value] ?? null,
            'recorded_at' => $local($request->recordedAt()),
            'result_files' => $request->resultFiles(),
            'annulled' => $annulledBy === null || $annulledAt === null || $annulReason === null ? null : [
                'by' => $annulledBy->value,
                'by_name' => $names[$annulledBy->value] ?? null,
                'at' => $local($annulledAt),
                'reason' => $annulReason->value,
            ],
            'may_remove' => $open && ! $request->hasResults(),
            'may_annul' => $open && $request->hasResults(),
            'version' => $request->version(),
        ];
    }

    /**
     * Every user a list of requests names: requesters, recorders and who annulled.
     *
     * @param  list<ExamRequest>  $requests
     * @return list<string>
     */
    public static function userIdsOf(array $requests): array
    {
        $ids = [];

        foreach ($requests as $request) {
            $ids[$request->requesterId()->value] = true;
            $ids[$request->recordedBy()->value] = true;

            if ($request->annulledBy() !== null) {
                $ids[$request->annulledBy()->value] = true;
            }
        }

        return array_map(strval(...), array_keys($ids));
    }
}
