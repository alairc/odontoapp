<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\ScheduleAppointment;
use OdontoApp\Scheduling\Application\Appointments\ScheduleAppointmentCommand;
use OdontoApp\Scheduling\Interfaces\Http\Requests\ScheduleAppointmentRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/agendas/{professional}/appointments: books a treatment or a commitment (201), with schedule.manage (RN-AGE-048). */
final readonly class ScheduleAppointmentController
{
    public function __construct(
        private ScheduleAppointment $scheduleAppointment,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ScheduleAppointmentRequest $request, string $professional): JsonResponse
    {
        $appointment = $this->scheduleAppointment->handle(new ScheduleAppointmentCommand(
            $this->actor->get(),
            new Uuid($professional),
            $request->optionalText('kind'),
            $request->optionalText('date'),
            $request->optionalText('start'),
            $request->optionalText('end'),
            $request->optionalText('patient_id'),
            $request->optionalText('description'),
            $request->optionalText('note'),
            $request->confirmations(),
        ));

        return new JsonResponse(['data' => $appointment], 201);
    }
}
