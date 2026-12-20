<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\ChangeAppointmentStatus;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AppointmentStatusRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/appointments/{appointment}/status: changes the status (RN-AGE-030), with schedule.manage. */
final readonly class AppointmentStatusController
{
    public function __construct(
        private ChangeAppointmentStatus $changeStatus,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AppointmentStatusRequest $request, string $appointment): JsonResponse
    {
        return new JsonResponse(['data' => $this->changeStatus->handle(
            $this->actor->get(),
            new Uuid($appointment),
            $request->version(),
            $request->optionalText('status'),
            $request->optionalText('reason'),
        )]);
    }
}
