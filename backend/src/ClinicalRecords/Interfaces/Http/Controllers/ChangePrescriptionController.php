<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ChangePrescription;
use OdontoApp\ClinicalRecords\Interfaces\Http\Requests\PrescriptionRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/prescriptions/{prescription}: changes a prescription draft, with clinical.documents (RN-PRO-046). */
final readonly class ChangePrescriptionController
{
    public function __construct(
        private ChangePrescription $changePrescription,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PrescriptionRequest $request, string $prescription): JsonResponse
    {
        return new JsonResponse(['data' => $this->changePrescription->handle($this->actor->get(), new Uuid($prescription), $request->version(), $request->prescription())]);
    }
}
