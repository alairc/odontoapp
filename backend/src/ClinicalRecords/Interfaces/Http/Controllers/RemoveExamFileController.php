<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\RemoveExamFile;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/exam-files/{file}: removes a result file, logically (RN-PRO-033). */
final readonly class RemoveExamFileController
{
    public function __construct(
        private RemoveExamFile $removeFile,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $file): JsonResponse
    {
        return new JsonResponse(['data' => $this->removeFile->handle($this->actor->get(), new Uuid($file))]);
    }
}
