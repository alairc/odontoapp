<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Blocks\CreateAgendaBlock;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AgendaBlockRequest;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** POST /api/v1/agendas/{professional}/blocks: a one-off block (201), with the active appointments under it (RN-AGE-022, 023). */
final readonly class CreateAgendaBlockController
{
    public function __construct(
        private CreateAgendaBlock $createBlock,
        private CurrentActor $actor,
    ) {}

    public function __invoke(AgendaBlockRequest $request, string $professional): JsonResponse
    {
        $result = $this->createBlock->handle($this->actor->get(), new Uuid($professional), $request->block());

        return new JsonResponse(['data' => $result['block'], 'affected' => $result['affected']], 201);
    }
}
