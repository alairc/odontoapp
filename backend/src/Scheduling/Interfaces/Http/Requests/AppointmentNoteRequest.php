<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

/** PUT appointments/{appointment}/note: the new note; empty or null clears it (RN-AGE-015). */
final class AppointmentNoteRequest extends AppointmentChangeRequest
{
    protected function changeRules(): array
    {
        return ['note' => ['present', 'nullable', 'string', 'max:2000']];
    }
}
