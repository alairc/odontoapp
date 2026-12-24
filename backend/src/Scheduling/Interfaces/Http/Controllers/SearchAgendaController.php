<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\Scheduling\Application\Agenda\SearchAgenda;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/agendas/{professional}/appointments?q=: the agenda's appointments by the patient's name, without permission (RN-AGE-045, 048). */
final readonly class SearchAgendaController
{
    public function __construct(private SearchAgenda $searchAgenda) {}

    public function __invoke(Request $request, string $professional): JsonResponse
    {
        $query = $request->input('q');

        return new JsonResponse(['data' => $this->searchAgenda->handle(new Uuid($professional), is_string($query) ? $query : null)]);
    }
}
