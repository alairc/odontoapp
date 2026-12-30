<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Contracts\Members;

/** The seats of the current clinic, for the use of the plan (RN-ASS-012). */
interface ClinicSeats
{
    public function inUse(): SeatsInUse;
}
