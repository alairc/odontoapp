<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use DateTimeImmutable;
use DateTimeInterface;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFile;

/**
 * A result file as the API shows it: name, type, size, whether it has a
 * thumbnail (D-078), who sent it and whether it may still be removed (not
 * when its request is annulled, T-210). The bytes come only by a signed
 * link (RN-PRO-030).
 *
 * @phpstan-type ExamFileData array{
 *     id: string,
 *     request_id: string,
 *     name: string,
 *     type: string,
 *     media_type: string,
 *     size_bytes: int,
 *     previewable: bool,
 *     uploaded_by: string,
 *     uploaded_by_name: string|null,
 *     uploaded_at: string,
 *     may_remove: bool,
 * }
 */
final class ExamFileView
{
    /**
     * @param  array<string, string>  $names  user id => name
     * @return ExamFileData
     */
    public static function of(ExamFile $file, array $names, DateTimeImmutable $now, bool $requestAnnulled): array
    {
        return [
            'id' => $file->id()->value,
            'request_id' => $file->requestId()->value,
            'name' => $file->name()->value,
            'type' => $file->type()->value,
            'media_type' => $file->type()->mediaType(),
            'size_bytes' => $file->sizeBytes(),
            'previewable' => $file->type()->previewable(),
            'uploaded_by' => $file->uploadedBy()->value,
            'uploaded_by_name' => $names[$file->uploadedBy()->value] ?? null,
            'uploaded_at' => $file->uploadedAt()->setTimezone($now->getTimezone())->format(DateTimeInterface::ATOM),
            'may_remove' => ! $requestAnnulled,
        ];
    }
}
