<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\ListExamCatalog;

/** GET /api/v1/exam-groups: the exam catalog of the clinic (RN-PRO-020). */
final readonly class ExamCatalogController
{
    public function __construct(private ListExamCatalog $listCatalog) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->listCatalog->handle()]);
    }
}
