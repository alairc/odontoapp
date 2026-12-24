<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\CreateExamGroup;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\CatalogNameRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** POST /api/v1/exam-groups: creates a group of the exam catalog (RN-PRO-020). */
final readonly class CreateExamGroupController
{
    public function __construct(
        private CreateExamGroup $createGroup,
        private CurrentActor $actor,
    ) {}

    public function __invoke(CatalogNameRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->createGroup->handle($this->actor->get(), $request->name())], 201);
    }
}
