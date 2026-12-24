<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Preferences\GetAgendaPreferences;

/** GET /api/v1/agenda-preferences: the logged-in user's choices on the agenda (RN-AGE-042, T-154). */
final readonly class AgendaPreferencesController
{
    public function __construct(
        private GetAgendaPreferences $getPreferences,
        private CurrentActor $actor,
    ) {}

    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->getPreferences->handle($this->actor->get())]);
    }
}
