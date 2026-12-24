<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

/** How the agenda is shown: one professional's week or day, or one day side by side (RN-AGE-041, RN-AGE-046). */
enum AgendaView: string
{
    case Week = 'week';
    case Day = 'day';
    case SideBySide = 'side_by_side';
}
