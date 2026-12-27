<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Exams\RemoveExamRequest;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\VersionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/exam-requests/{request}: removes an exam request without results (D-082). */
final readonly class RemoveExamRequestController
{
    public function __construct(
        private RemoveExamRequest $removeRequest,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $input, string $request): Response
    {
        $this->removeRequest->handle($this->actor->get(), new Uuid($request), $input->version());

        return new Response(status: 204);
    }
}
