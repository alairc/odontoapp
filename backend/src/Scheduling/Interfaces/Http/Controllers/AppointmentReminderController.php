<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\MarkAppointmentReminder;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AppointmentReminderRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** PUT /api/v1/appointments/{appointment}/reminder: marks or clears "reminder done" (RN-AGE-031), with schedule.manage. */
final readonly class AppointmentReminderController
{
    public function __construct(
        private MarkAppointmentReminder $markReminder,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AppointmentReminderRequest $request, string $appointment): JsonResponse
    {
        return new JsonResponse(['data' => $this->markReminder->handle($this->actor->get(), new Uuid($appointment), $request->version(), $request->done())]);
    }
}
