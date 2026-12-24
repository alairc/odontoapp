<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\WorkingHours\ChangeWorkingHours;
use OdontoApp\Scheduling\Application\WorkingHours\ChangeWorkingHoursCommand;
use OdontoApp\Scheduling\Interfaces\Http\Requests\WorkingHoursRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * PUT /api/v1/agendas/{professional}/working-hours: a new grid from a day on, with
 * schedule.configure (RN-AGE-007, 021); 200 with the appointments it no longer takes.
 */
final readonly class ChangeWorkingHoursController
{
    public function __construct(
        private ChangeWorkingHours $changeWorkingHours,
        private CurrentActor $actor,
    ) {}

    public function __invoke(WorkingHoursRequest $request, string $professional): JsonResponse
    {
        $affected = $this->changeWorkingHours->handle(new ChangeWorkingHoursCommand(
            $this->actor->get(),
            new Uuid($professional),
            $request->effectiveFrom(),
            $request->workingHours(),
        ));

        return new JsonResponse(['data' => ['affected' => $affected]]);
    }
}
