<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Scheduling\Application\Waitlist\WaitlistRequestCommand;

/** POST waitlist: the patient and the preferences (RN-AGE-050). */
final class AddWaitlistRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['patient_id' => ['nullable', 'string', 'max:64'], ...WaitlistFields::rules()];
    }

    public function command(Actor $actor): WaitlistRequestCommand
    {
        return new WaitlistRequestCommand($actor, WaitlistFields::text($this, 'patient_id'), WaitlistFields::text($this, 'professional_id'), WaitlistFields::preferences($this));
    }
}
