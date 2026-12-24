<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

/** PUT appointments/{appointment}/reminder: mark or clear "reminder done" (RN-AGE-031). */
final class AppointmentReminderRequest extends AppointmentChangeRequest
{
    protected function changeRules(): array
    {
        return ['done' => ['required', 'boolean']];
    }

    public function done(): bool
    {
        return $this->boolean('done');
    }
}
