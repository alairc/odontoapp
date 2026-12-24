<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\RequestExams;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\ExamRequestRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/patients/{patient}/exam-requests: requests exams for a patient, with clinical.write (RN-PRO-021, D-074). */
final readonly class RequestExamsController
{
    public function __construct(
        private RequestExams $requestExams,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ExamRequestRequest $request, string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->requestExams->handle(
            $this->actor->get(),
            new Uuid($patient),
            $request->text('requester_id'),
            $request->text('date'),
            $request->examIds(),
            $request->text('note'),
        )], 201);
    }
}
