<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\IssueExamFileLink;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/exam-files/{file}/link: a 5-minute link to the bytes of a result file (RN-PRO-030). */
final readonly class ExamFileLinkController
{
    public function __construct(
        private IssueExamFileLink $issueLink,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $file): JsonResponse
    {
        return new JsonResponse(['data' => $this->issueLink->handle($this->actor->get(), new Uuid($file))]);
    }
}
