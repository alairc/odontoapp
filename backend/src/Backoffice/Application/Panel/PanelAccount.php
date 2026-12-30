<?php

declare(strict_types=1);

namespace OdontoApp\Backoffice\Application\Panel;

use DateTimeImmutable;

/** An account in a list of the panel (RN-BKO-030), with the day that puts it there. */
final readonly class PanelAccount
{
    /**
     * @param  DateTimeImmutable  $day  the last day of the trial, or the first of the block
     * @param  int  $days  left of the trial (0 on the last one), or blocked (the first counts as 1)
     */
    public function __construct(
        public string $clinicId,
        public string $tradeName,
        public DateTimeImmutable $day,
        public int $days,
    ) {}
}
