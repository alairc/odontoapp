<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Application\Blocks;

use OdontoApp\Scheduling\Application\WorkingHours\ProfessionalAgendas;
use OdontoApp\Scheduling\Domain\AgendaBlock;
use OdontoApp\Scheduling\Domain\AgendaBlockRepository;
use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The one-off blocks of a professional's agenda that are not over yet, by
 * start (RN-AGE-022).
 *
 * @phpstan-import-type AgendaBlockData from AgendaBlockView
 */
#[NoPermissionRequired(reason: 'Every member of the clinic sees every agenda (RN-AGE-048, D-062).')]
final readonly class ListAgendaBlocks
{
    public function __construct(
        private ProfessionalAgendas $professionals,
        private AgendaBlockRepository $blocks,
        private Clock $clock,
    ) {}

    /**
     * @return list<AgendaBlockData>
     *
     * @throws DomainException PROFESSIONAL_NOT_FOUND
     */
    public function handle(Uuid $professionalId): array
    {
        $this->professionals->assertHasAgenda($professionalId);

        return array_map(
            static fn (AgendaBlock $block): array => AgendaBlockView::of($block),
            $this->blocks->endingFrom($professionalId, CalendarDate::of($this->clock->today())),
        );
    }
}
