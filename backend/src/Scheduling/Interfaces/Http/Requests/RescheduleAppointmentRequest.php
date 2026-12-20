<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use OdontoApp\Scheduling\Application\Appointments\AppointmentChecks;

/** PUT appointments/{appointment}/time: the new day and times, and the warnings confirmed (RN-AGE-013). */
final class RescheduleAppointmentRequest extends AppointmentChangeRequest
{
    protected function changeRules(): array
    {
        return [
            'date' => ['required', 'string', 'max:30'],
            'start' => ['required', 'string', 'max:10'],
            'end' => ['required', 'string', 'max:10'],
            'confirmations' => ['sometimes', 'array', 'max:'.count(AppointmentChecks::CONFIRMABLE)],
            'confirmations.*' => ['string', 'in:'.implode(',', AppointmentChecks::CONFIRMABLE)],
        ];
    }

    /**
     * @return list<string>
     */
    public function confirmations(): array
    {
        /** @var list<string> */
        return array_values(array_unique(array_filter((array) $this->input('confirmations', []), 'is_string')));
    }
}
