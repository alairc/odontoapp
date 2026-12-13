<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: the profile of the new kind is checked by the domain (RN-IAM-013, RN-IAM-016). */
final class ChangeUserKindRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'max:30'],
            'agenda_color' => ['nullable', 'string', 'max:30'],
            'cro_number' => ['nullable', 'string', 'max:30'],
            'cro_state' => ['nullable', 'string', 'max:10'],
        ];
    }
}
