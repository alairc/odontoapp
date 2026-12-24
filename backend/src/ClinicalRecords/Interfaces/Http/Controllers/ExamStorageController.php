<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\ShowExamStorage;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;

/** GET /api/v1/exam-storage: the clinic's exam storage, used and limit (RN-PRO-034). */
final readonly class ExamStorageController
{
    public function __construct(
        private ShowExamStorage $showStorage,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->showStorage->handle($this->actor->get())]);
    }
}
