<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\DraftPrescription;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\PrescriptionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/patients/{patient}/prescriptions: a prescription draft, with clinical.documents (RN-PRO-042, RN-PRO-046). */
final readonly class DraftPrescriptionController
{
    public function __construct(
        private DraftPrescription $draftPrescription,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PrescriptionRequest $request, string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->draftPrescription->handle($this->actor->get(), new Uuid($patient), $request->prescription())], 201);
    }
}
