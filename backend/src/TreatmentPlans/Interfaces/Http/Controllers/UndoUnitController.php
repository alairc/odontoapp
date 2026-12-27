<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Plans\UndoUnit;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\VersionRequest;

/** DELETE /api/v1/treatment-plans/{plan}/executions/{execution}: undoes a unit done, keeping its record (RN-PLA-014). */
final readonly class UndoUnitController
{
    public function __construct(
        private UndoUnit $undoUnit,
        private CurrentActor $actor,
    ) {}

    public function __invoke(VersionRequest $input, string $plan, string $execution): JsonResponse
    {
        return new JsonResponse(['data' => $this->undoUnit->handle($this->actor->get(), new Uuid($plan), new Uuid($execution), $input->version())]);
    }
}
