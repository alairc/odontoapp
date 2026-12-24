<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Agenda\ViewAgendasSideBySide;

/** GET /api/v1/agendas?date=&professionals[]=: one day of several agendas side by side, without permission (RN-AGE-046, 048). */
final readonly class AgendasSideBySideController
{
    public function __construct(
        private ViewAgendasSideBySide $viewAgendas,
        private CurrentActor $actor,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $date = $request->query('date');
        $professionals = array_values(array_filter((array) $request->query('professionals', []), 'is_string'));

        return new JsonResponse(['data' => $this->viewAgendas->handle($this->actor->get(), $professionals, is_string($date) ? $date : null)]);
    }
}
