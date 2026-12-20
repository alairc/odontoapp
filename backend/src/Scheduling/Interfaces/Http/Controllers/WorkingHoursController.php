<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Scheduling\Application\WorkingHours\GetWorkingHours;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/agendas/{professional}/working-hours: the grid in force today and the scheduled changes (RN-AGE-007, 021). */
final readonly class WorkingHoursController
{
    public function __construct(private GetWorkingHours $getWorkingHours) {}

    public function __invoke(string $professional): JsonResponse
    {
        $view = $this->getWorkingHours->handle(new Uuid($professional));

        return new JsonResponse(['data' => ['current' => $view->current, 'scheduled' => $view->scheduled]]);
    }
}
