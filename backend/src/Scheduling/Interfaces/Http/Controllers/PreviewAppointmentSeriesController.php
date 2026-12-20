<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Appointments\PreviewAppointmentSeries;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AppointmentSeriesRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/agendas/{professional}/appointment-series/preview: the dates of a repeated booking, nothing stored (200), with schedule.manage (RN-AGE-012, RN-AGE-017). */
final readonly class PreviewAppointmentSeriesController
{
    public function __construct(
        private PreviewAppointmentSeries $useCase,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AppointmentSeriesRequest $request, string $professional): JsonResponse
    {
        $preview = $this->useCase->handle($request->seriesCommand($this->actor->get(), new Uuid($professional)));

        return new JsonResponse(['data' => $preview]);
    }
}
