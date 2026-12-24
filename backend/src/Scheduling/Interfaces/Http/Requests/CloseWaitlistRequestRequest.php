<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

/** POST waitlist/{request}/close: only the version seen; no reason (D-066). */
final class CloseWaitlistRequestRequest extends AppointmentChangeRequest
{
    protected function changeRules(): array
    {
        return [];
    }
}
