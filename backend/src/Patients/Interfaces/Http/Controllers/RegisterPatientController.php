<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Patients\Application\RegisterPatient\RegisterPatient;
use OdontoApp\Patients\Application\RegisterPatient\RegisterPatientCommand;
use OdontoApp\Patients\Interfaces\Http\Requests\PatientRequest;

/** POST /api/v1/patients: registers a patient of the clinic (201), with patients.manage (PRD-002 §2.1). */
final readonly class RegisterPatientController
{
    public function __construct(
        private RegisterPatient $registerPatient,
        private CurrentActor $actor,
    ) {}

    public function __invoke(PatientRequest $request): JsonResponse
    {
        $patientId = $this->registerPatient->handle(new RegisterPatientCommand($this->actor->get(), $request->patientInput()));

        return new JsonResponse(['data' => ['patient_id' => $patientId->value]], 201);
    }
}
