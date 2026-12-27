<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\UploadExamFile;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\ExamFileUploadRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/exam-requests/{request}/files: one result file, multipart (RN-PRO-031, ADR-0017 §2). */
final readonly class UploadExamFileController
{
    public function __construct(
        private UploadExamFile $uploadFile,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ExamFileUploadRequest $input, string $request): JsonResponse
    {
        $file = $input->upload();
        $contents = $file === null ? false : fopen($file->getRealPath(), 'rb');

        try {
            return new JsonResponse(['data' => $this->uploadFile->handle(
                $this->actor->get(),
                new Uuid($request),
                $contents === false ? null : $contents,
                $file?->getClientOriginalName(),
                (int) $file?->getSize(),
            )], 201);
        } finally {
            if (is_resource($contents)) {
                fclose($contents);
            }
        }
    }
}
