<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Scheduling\Application\Appointments\AppointmentChecks;
use OdontoApp\Scheduling\Application\Appointments\ScheduleAppointmentCommand;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Shape only: the rules of an appointment (RN-AGE-003 to 016) are checked by
 * the application and the domain, all at once. A commitment carries no patient
 * and a treatment no description (RN-AGE-011, RN-AGE-012).
 */
class ScheduleAppointmentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'max:20'],
            'date' => ['required', 'string', 'max:30'],
            'start' => ['required', 'string', 'max:10'],
            'end' => ['required', 'string', 'max:10'],
            'patient_id' => ['nullable', 'string', 'max:64', 'prohibited_if:kind,commitment'],
            'description' => ['nullable', 'string', 'max:2000', 'prohibited_if:kind,treatment'],
            'note' => ['nullable', 'string', 'max:2000'],
            'waitlist_request_id' => ['nullable', 'string', 'max:64', 'prohibited_if:kind,commitment'],
            'confirmations' => ['sometimes', 'array', 'max:'.count(AppointmentChecks::CONFIRMABLE)],
            'confirmations.*' => ['string', 'in:'.implode(',', AppointmentChecks::CONFIRMABLE)],
        ];
    }

    public function optionalText(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : null;
    }

    /**
     * @return list<string>
     */
    public function confirmations(): array
    {
        /** @var list<string> */
        return array_values(array_unique(array_filter((array) $this->input('confirmations', []), 'is_string')));
    }

    public function command(Actor $actor, Uuid $professionalId): ScheduleAppointmentCommand
    {
        return new ScheduleAppointmentCommand(
            $actor,
            $professionalId,
            $this->optionalText('kind'),
            $this->optionalText('date'),
            $this->optionalText('start'),
            $this->optionalText('end'),
            $this->optionalText('patient_id'),
            $this->optionalText('description'),
            $this->optionalText('note'),
            $this->confirmations(),
            $this->optionalText('waitlist_request_id'),
        );
    }
}
