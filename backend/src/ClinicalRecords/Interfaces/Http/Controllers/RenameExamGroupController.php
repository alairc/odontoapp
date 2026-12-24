<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\RenameExamGroup;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionedNameRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/exam-groups/{group}: renames a group of the exam catalog (RN-PRO-020). */
final readonly class RenameExamGroupController
{
    public function __construct(
        private RenameExamGroup $renameGroup,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionedNameRequest $request, string $group): JsonResponse
    {
        return new JsonResponse(['data' => $this->renameGroup->handle($this->actor->get(), new Uuid($group), $request->version(), $request->name())]);
    }
}
