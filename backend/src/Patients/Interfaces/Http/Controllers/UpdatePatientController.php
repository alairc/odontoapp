<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Patients\Application\UpdatePatient\UpdatePatient;
use OdontoApp\Patients\Application\UpdatePatient\UpdatePatientCommand;
use OdontoApp\Patients\Interfaces\Http\Requests\UpdatePatientRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/patients/{patient}: edits the record of a patient (204), with patients.manage (PRD-002 §2.1). */
final readonly class UpdatePatientController
{
    public function __construct(
        private UpdatePatient $updatePatient,
        private CurrentActor $actor,
    ) {}

    public function __invoke(UpdatePatientRequest $request, string $patient): Response
    {
        $this->updatePatient->handle(new UpdatePatientCommand(
            $this->actor->get(),
            new Uuid($patient),
            $request->version(),
            $request->patientInput(),
        ));

        return new Response(status: 204);
    }
}
