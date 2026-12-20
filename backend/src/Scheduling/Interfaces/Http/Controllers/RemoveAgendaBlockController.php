<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Controllers;

use Illuminate\Http\Response;
use OdontoApp\IdentityAccess\Contracts\Authorization\CurrentActor;
use OdontoApp\Scheduling\Application\Blocks\RemoveAgendaBlock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** DELETE /api/v1/agenda-blocks/{block}: removes a one-off block (204), with schedule.configure. */
final readonly class RemoveAgendaBlockController
{
    public function __construct(
        private RemoveAgendaBlock $removeBlock,
        private CurrentActor $actor,
    ) {}

    public function __invoke(string $block): Response
    {
        $this->removeBlock->handle($this->actor->get(), new Uuid($block));

        return new Response(status: 204);
    }
}
