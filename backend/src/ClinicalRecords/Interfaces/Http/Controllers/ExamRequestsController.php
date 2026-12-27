<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\ListExamRequests;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/patients/{patient}/exam-requests: the exam requests of a patient, with clinical.view (PRD-004 §3). */
final readonly class ExamRequestsController
{
    public function __construct(
        private ListExamRequests $listRequests,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->listRequests->handle($this->actor->get(), new Uuid($patient))]);
    }
}
