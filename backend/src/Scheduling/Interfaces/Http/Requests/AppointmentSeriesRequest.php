<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Scheduling\Application\Appointments\AppointmentSeriesCommand;
use OdontoApp\Scheduling\Domain\ValueObject\Repetition;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Shape of a repeated booking: the booking form plus "repeat". A treatment
 * gives repeat.every, repeat.times and, after the preview, the dates left out
 * (RN-AGE-017); a commitment gives repeat.until (RN-AGE-012). The rules are
 * checked by the application and the domain.
 */
final class AppointmentSeriesRequest extends ScheduleAppointmentRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'repeat' => ['required', 'array'],
            'waitlist_request_id' => ['prohibited'],
            'repeat.every' => ['nullable', 'string', 'max:20', 'prohibited_if:kind,commitment'],
            'repeat.times' => ['nullable', 'integer', 'prohibited_if:kind,commitment'],
            'repeat.until' => ['nullable', 'string', 'max:30', 'prohibited_if:kind,treatment'],
            'repeat.except' => ['sometimes', 'array', 'max:'.Repetition::MAX_TIMES, 'prohibited_if:kind,commitment'],
            'repeat.except.*' => ['string', 'max:30'],
        ];
    }

    public function seriesCommand(Actor $actor, Uuid $professionalId): AppointmentSeriesCommand
    {
        $times = $this->input('repeat.times');
        /** @var list<string> $except */
        $except = array_values(array_filter((array) $this->input('repeat.except', []), 'is_string'));

        return new AppointmentSeriesCommand(
            $this->command($actor, $professionalId),
            $this->optionalText('repeat.every'),
            is_numeric($times) ? (int) $times : null,
            $this->optionalText('repeat.until'),
            $except,
        );
    }
}
