<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\ClinicalRecords\Application\Prescriptions\ListPrescriptions;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/patients/{patient}/prescriptions: the prescriptions of a patient, with clinical.view (RN-PRO-046). */
final readonly class PrescriptionsController
{
    public function __construct(
        private ListPrescriptions $listPrescriptions,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->listPrescriptions->handle($this->actor->get(), new Uuid($patient))]);
    }
}
