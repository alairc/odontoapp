<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

use OdontoApp\Scheduling\Domain\ValueObject\CalendarDate;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

interface AgendaBlockRepository
{
    public function add(AgendaBlock $block): void;

    /**
     * @throws DomainException BLOCK_NOT_FOUND, also for a block of another clinic (ADR-0004)
     */
    public function get(Uuid $id): AgendaBlock;

    public function remove(AgendaBlock $block): void;

    /**
     * The blocks of the professional whose range includes the day.
     *
     * @return list<AgendaBlock>
     */
    public function onDay(Uuid $professionalId, CalendarDate $day): array;

    /**
     * The blocks of the professional that end on the day or after it, by start.
     *
     * @return list<AgendaBlock>
     */
    public function endingFrom(Uuid $professionalId, CalendarDate $day): array;

    /**
     * The professional's one-off blocks that touch any day from one date to the other, both included.
     *
     * @return list<AgendaBlock>
     */
    public function overlapping(Uuid $professionalId, CalendarDate $from, CalendarDate $to): array;
}
