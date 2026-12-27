<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Agenda\ViewAgenda;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/agendas/{professional}/days?from=&to=: the week or the day of one agenda, without permission (RN-AGE-041, 044, 048). */
final readonly class AgendaDaysController
{
    public function __construct(
        private ViewAgenda $viewAgenda,
        private CurrentActor $actor,
    ) {}

    public function __invoke(Request $request, string $professional): JsonResponse
    {
        $text = static fn (mixed $value): ?string => is_string($value) ? $value : null;

        return new JsonResponse(['data' => $this->viewAgenda->handle($this->actor->get(), new Uuid($professional), $text($request->input('from')), $text($request->input('to')))]);
    }
}
