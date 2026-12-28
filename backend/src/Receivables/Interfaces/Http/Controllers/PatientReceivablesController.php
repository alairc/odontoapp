<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Receivables\Application\Accounts\ShowPatientReceivables;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/patients/{patient}/receivables: what the patient owes and whether they are defaulting (RN-FIN-022). */
final readonly class PatientReceivablesController
{
    public function __construct(
        private ShowPatientReceivables $showPatientReceivables,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $patient): JsonResponse
    {
        return new JsonResponse(['data' => $this->showPatientReceivables->handle($this->actor->get(), new Uuid($patient))]);
    }
}
