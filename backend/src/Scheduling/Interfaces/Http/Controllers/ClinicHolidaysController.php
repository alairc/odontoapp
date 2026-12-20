<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Scheduling\Application\Holidays\ListClinicHolidays;

/** GET /api/v1/clinic-holidays: the clinic's own holidays not over yet, without permission (RN-AGE-040, 048). */
final readonly class ClinicHolidaysController
{
    public function __construct(private ListClinicHolidays $listHolidays) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->listHolidays->handle()]);
    }
}
