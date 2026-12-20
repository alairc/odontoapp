<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\ScheduleAppointment;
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
        $appointment = $this->scheduleAppointment->handle($request->command($this->actor->get(), new Uuid($professional)));

        return new JsonResponse(['data' => $appointment], 201);
    }
}
