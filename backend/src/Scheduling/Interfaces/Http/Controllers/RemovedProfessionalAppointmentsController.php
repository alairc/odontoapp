<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Scheduling\Application\Agenda\RemovedProfessionalAppointments;

/** GET /api/v1/removed-professional-appointments: the future active appointments of professionals without an agenda, without permission (RN-AGE-047, 048). */
final readonly class RemovedProfessionalAppointmentsController
{
    public function __construct(private RemovedProfessionalAppointments $removedProfessionalAppointments) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->removedProfessionalAppointments->handle()]);
    }
}
