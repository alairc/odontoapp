<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Domain;

/**
 * Where a waiting-list request stands (RN-AGE-052): open on the list, fitted
 * into the agenda ("Encaixado") or closed by hand. An open request past its
 * last day is shown as expired; nothing writes that.
 */
enum WaitlistStatus: string
{
    case Open = 'open';
    case Fitted = 'fitted';
    case Closed = 'closed';
}
