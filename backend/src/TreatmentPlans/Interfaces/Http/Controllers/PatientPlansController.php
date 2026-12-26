<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\ListPatientPlans;

/** GET /api/v1/patients/{patient}/treatment-plans: the plans of a patient, with plans.view (RN-PLA-005). */
final readonly class PatientPlansController
{
    public function __construct(
        private ListPatientPlans $listPatientPlans,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->listPatientPlans->handle($this->actor->get(), new Uuid($patient))]);
    }
}
