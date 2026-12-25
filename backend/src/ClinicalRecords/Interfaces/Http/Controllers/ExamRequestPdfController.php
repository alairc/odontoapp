<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\ClinicalRecords\Application\Exams\PrintExamRequest;
use OdontoApp\ClinicalRecords\Interfaces\Http\PdfResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/exam-requests/{request}/pdf: the PDF of an exam request, with clinical.view (RN-PRO-022). */
final readonly class ExamRequestPdfController
{
    public function __construct(
        private PrintExamRequest $printExamRequest,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $request): Response
    {
        return PdfResponse::of($this->printExamRequest->handle($this->actor->get(), new Uuid($request)));
    }
}
