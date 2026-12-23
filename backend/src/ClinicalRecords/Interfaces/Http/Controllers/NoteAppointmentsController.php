<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\ClinicalRecords\Application\Notes\ListNoteAppointments;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/patients/{patient}/clinical-notes/appointments?date=: the patient's appointments of the day, to link the evolution (RN-PRO-006). */
final readonly class NoteAppointmentsController
{
    public function __construct(
        private ListNoteAppointments $listAppointments,
        private CurrentActor $actor,
    ) {}

    public function __invoke(Request $request, string $patient): JsonResponse
    {
        $date = $request->input('date');

        return new JsonResponse(['data' => $this->listAppointments->handle($this->actor->get(), new Uuid($patient), is_string($date) ? $date : null)]);
    }
}
