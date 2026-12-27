<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\ChangeCatalogExam;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\CatalogExamChangeRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/exam-groups/{group}/exams/{exam}: renames, inactivates or reactivates an exam (RN-PRO-020). */
final readonly class ChangeCatalogExamController
{
    public function __construct(
        private ChangeCatalogExam $changeExam,
        private CurrentActor $actor,
    ) {}

    public function __invoke(CatalogExamChangeRequest $request, string $group, string $exam): JsonResponse
    {
        return new JsonResponse(['data' => $this->changeExam->handle(
            $this->actor->get(),
            new Uuid($group),
            new Uuid($exam),
            $request->version(),
            $request->name(),
            $request->active(),
        )]);
    }
}
