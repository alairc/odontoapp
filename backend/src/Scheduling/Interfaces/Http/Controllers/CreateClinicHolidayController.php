<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Holidays\CreateClinicHoliday;
use OdontoApp\Scheduling\Interfaces\Http\Requests\ClinicHolidayRequest;

/** POST /api/v1/clinic-holidays: a holiday of the clinic's own (201), with the active appointments it closes (RN-AGE-040). */
final readonly class CreateClinicHolidayController
{
    public function __construct(
        private CreateClinicHoliday $createHoliday,
        private CurrentActor $actor,
    ) {}

    public function __invoke(ClinicHolidayRequest $request): JsonResponse
    {
        $result = $this->createHoliday->handle($this->actor->get(), $request->holiday());

        return new JsonResponse(['data' => $result['holiday'], 'affected' => $result['affected']], 201);
    }
}
