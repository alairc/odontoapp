<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\GetAppointment;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/appointments/{appointment}: one appointment of the clinic, without permission (RN-AGE-048). */
final readonly class AppointmentController
{
    public function __construct(
        private GetAppointment $getAppointment,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $appointment): JsonResponse
    {
        return new JsonResponse(['data' => $this->getAppointment->handle($this->actor->get(), new Uuid($appointment))]);
    }
}
