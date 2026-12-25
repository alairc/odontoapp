<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ShowPrescription;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/prescriptions/{prescription}: one prescription, with clinical.view (RN-PRO-046). */
final readonly class PrescriptionController
{
    public function __construct(
        private ShowPrescription $showPrescription,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $prescription): JsonResponse
    {
        return new JsonResponse(['data' => $this->showPrescription->handle($this->actor->get(), new Uuid($prescription))]);
    }
}
