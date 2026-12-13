<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\IdentityAccess\Application\CurrentUser\GetCurrentUser;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/me: the logged-in user and their clinic. */
final readonly class MeController
{
    public function __construct(private GetCurrentUser $getCurrentUser) {}

    public function __invoke(Request $request): JsonResponse
    {
        $view = $this->getCurrentUser->handle(new Uuid((string) $request->user()?->getAuthIdentifier()));

        return new JsonResponse(['data' => [
            'id' => $view->id,
            'name' => $view->name,
            'email' => $view->email,
            'kind' => $view->kind,
            'titular' => $view->titular,
            'agenda_color' => $view->agendaColor,
            'cro' => $view->croNumber === null ? null : ['number' => $view->croNumber, 'state' => $view->croState],
            'clinic' => ['id' => $view->clinicId, 'name' => $view->clinicName],
        ], 'meta' => ['time_zone' => $view->timeZone]], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
