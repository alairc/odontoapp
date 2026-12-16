<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: the profile rules (RN-IAM-013, RN-IAM-016) are checked by the domain, all at once. */
final class UpdateUserProfileRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:300'],
            'agenda_color' => ['nullable', 'string', 'max:30'],
            'cro_number' => ['nullable', 'string', 'max:30'],
            'cro_state' => ['nullable', 'string', 'max:10'],
        ];
    }
}
