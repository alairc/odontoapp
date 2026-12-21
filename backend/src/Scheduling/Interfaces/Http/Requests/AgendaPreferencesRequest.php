<?php

declare(strict_types=1);

namespace OdontoApp\Scheduling\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only: the rules of the preferences (RN-AGE-042, T-154) are checked by the domain, all at once. */
final class AgendaPreferencesRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'view' => ['required', 'string', 'max:20'],
            'date' => ['nullable', 'string', 'max:30'],
            'professional_id' => ['nullable', 'string', 'max:64'],
            'side_by_side' => ['present', 'array', 'max:20'],
            'side_by_side.*' => ['string', 'max:64'],
        ];
    }

    /**
     * @return array{view: mixed, date: mixed, professional_id: mixed, side_by_side: mixed}
     */
    public function preferences(): array
    {
        return [
            'view' => $this->input('view'),
            'date' => $this->input('date'),
            'professional_id' => $this->input('professional_id'),
            'side_by_side' => $this->input('side_by_side', []),
        ];
    }
}
