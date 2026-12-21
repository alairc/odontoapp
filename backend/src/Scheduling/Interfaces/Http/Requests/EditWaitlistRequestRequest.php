<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Scheduling\Application\Waitlist\WaitlistRequestCommand;

/** PUT waitlist/{request}: the whole preferences and the version seen; the patient stays (RN-AGE-050). */
final class EditWaitlistRequestRequest extends AppointmentChangeRequest
{
    protected function changeRules(): array
    {
        return ['patient_id' => ['prohibited'], ...WaitlistFields::rules()];
    }

    public function command(Actor $actor): WaitlistRequestCommand
    {
        return new WaitlistRequestCommand($actor, null, WaitlistFields::text($this, 'professional_id'), WaitlistFields::preferences($this));
    }
}
