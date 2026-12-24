<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Preferences\SaveAgendaPreferences;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AgendaPreferencesRequest;

/** PUT /api/v1/agenda-preferences: keeps the logged-in user's choices on the agenda (200), replacing the last (RN-AGE-042, T-154). */
final readonly class SaveAgendaPreferencesController
{
    public function __construct(
        private SaveAgendaPreferences $savePreferences,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AgendaPreferencesRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->savePreferences->handle($this->actor->get(), $request->preferences())]);
    }
}
