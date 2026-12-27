<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Exams\RemoveExamGroup;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/exam-groups/{group}: removes an empty group of the exam catalog (D-082). */
final readonly class RemoveExamGroupController
{
    public function __construct(
        private RemoveExamGroup $removeGroup,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $request, string $group): Response
    {
        $this->removeGroup->handle($this->actor->get(), new Uuid($group), $request->version());

        return new Response(status: 204);
    }
}
