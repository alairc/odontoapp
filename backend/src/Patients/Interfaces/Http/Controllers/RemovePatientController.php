<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Patients\Application\RemovePatient\RemovePatient;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/patients/{patient}: removes a patient, logically (204), with patients.delete (RN-PAC-030). */
final readonly class RemovePatientController
{
    public function __construct(
        private RemovePatient $removePatient,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $patient): Response
    {
        $this->removePatient->handle($this->actor->get(), new Uuid($patient));

        return new Response(status: 204);
    }
}
