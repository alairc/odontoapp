<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\AddCatalogExam;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionedNameRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/exam-groups/{group}/exams: adds an exam to a group of the catalog (RN-PRO-020). */
final readonly class AddCatalogExamController
{
    public function __construct(
        private AddCatalogExam $addExam,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionedNameRequest $request, string $group): JsonResponse
    {
        return new JsonResponse(['data' => $this->addExam->handle($this->actor->get(), new Uuid($group), $request->version(), $request->name())], 201);
    }
}
