<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\ScheduleAppointmentSeries;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AppointmentSeriesRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/agendas/{professional}/appointment-series: books a repeated treatment or commitment (201), with schedule.manage (RN-AGE-012, RN-AGE-017). */
final readonly class ScheduleAppointmentSeriesController
{
    public function __construct(
        private ScheduleAppointmentSeries $useCase,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AppointmentSeriesRequest $request, string $professional): JsonResponse
    {
        $series = $this->useCase->handle($request->seriesCommand($this->actor->get(), new Uuid($professional)));

        return new JsonResponse($series, 201);
    }
}
