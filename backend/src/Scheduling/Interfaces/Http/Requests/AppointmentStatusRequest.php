<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

/** PUT appointments/{appointment}/status: the new status and an optional reason, required to undo an attendance (RN-AGE-030, RN-AGE-036). */
final class AppointmentStatusRequest extends AppointmentChangeRequest
{
    protected function changeRules(): array
    {
        return [
            'status' => ['required', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
