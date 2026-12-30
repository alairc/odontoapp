<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Application\Port;

use OdontoApp\IdentityAccess\Contracts\Members\SeatsInUse;

/** Counts the seats of the current clinic before one more is taken. */
interface SeatCounter
{
    /**
     * Holds the seats of the clinic until the transaction ends, so that two
     * additions at the same time never pass the limit together.
     */
    public function countForUpdate(): SeatsInUse;
}
