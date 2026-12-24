<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\ChangeAppointmentNote;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AppointmentNoteRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/appointments/{appointment}/note: changes or clears the note (RN-AGE-015), with schedule.manage. */
final readonly class AppointmentNoteController
{
    public function __construct(
        private ChangeAppointmentNote $changeNote,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AppointmentNoteRequest $request, string $appointment): JsonResponse
    {
        return new JsonResponse(['data' => $this->changeNote->handle($this->actor->get(), new Uuid($appointment), $request->version(), $request->optionalText('note'))]);
    }
}
