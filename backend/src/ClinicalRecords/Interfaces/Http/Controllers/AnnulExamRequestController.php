<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Exams\AnnulExamRequest;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\AnnulExamRequestRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/exam-requests/{request}/annul: annuls an exam request with results, with a reason (RN-PRO-023). */
final readonly class AnnulExamRequestController
{
    public function __construct(
        private AnnulExamRequest $annulRequest,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AnnulExamRequestRequest $input, string $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->annulRequest->handle($this->actor->get(), new Uuid($request), $input->version(), $input->reason())]);
    }
}
