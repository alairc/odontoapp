<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\RescheduleAppointment;
use OdontoApp\Scheduling\Application\Appointments\RescheduleAppointmentCommand;
use OdontoApp\Scheduling\Interfaces\Http\Requests\RescheduleAppointmentRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/appointments/{appointment}/time: moves the appointment on its agenda (RN-AGE-013), with schedule.manage. */
final readonly class RescheduleAppointmentController
{
    public function __construct(
        private RescheduleAppointment $rescheduleAppointment,
        private CurrentActor $actor,
    ) {}

    public function __invoke(RescheduleAppointmentRequest $request, string $appointment): JsonResponse
    {
        return new JsonResponse(['data' => $this->rescheduleAppointment->handle(new RescheduleAppointmentCommand(
            $this->actor->get(),
            new Uuid($appointment),
            $request->version(),
            $request->optionalText('date'),
            $request->optionalText('start'),
            $request->optionalText('end'),
            $request->confirmations(),
        ))]);
    }
}
