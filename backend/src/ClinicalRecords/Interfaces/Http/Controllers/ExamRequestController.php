<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\ShowExamRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/exam-requests/{request}: one exam request, with clinical.view (PRD-004 §3). */
final readonly class ExamRequestController
{
    public function __construct(
        private ShowExamRequest $showRequest,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->showRequest->handle($this->actor->get(), new Uuid($request))]);
    }
}
