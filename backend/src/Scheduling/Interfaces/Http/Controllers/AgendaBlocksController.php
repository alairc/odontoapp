<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Scheduling\Application\Blocks\ListAgendaBlocks;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** GET /api/v1/agendas/{professional}/blocks: the one-off blocks not over yet, without permission (RN-AGE-048). */
final readonly class AgendaBlocksController
{
    public function __construct(private ListAgendaBlocks $listBlocks) {}

    public function __invoke(string $professional): JsonResponse
    {
        return new JsonResponse(['data' => $this->listBlocks->handle(new Uuid($professional))]);
    }
}
