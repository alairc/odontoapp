<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\Scheduling\Application\Holidays\ListHolidays;

/** GET /api/v1/holidays?from=&to=: the holidays day by day, national and the clinic's own, without permission (RN-AGE-040, 048). */
final readonly class HolidaysController
{
    public function __construct(private ListHolidays $listHolidays) {}

    public function __invoke(Request $request): JsonResponse
    {
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';

        return new JsonResponse(['data' => $this->listHolidays->handle($text($request->query('from')), $text($request->query('to')))]);
    }
}
