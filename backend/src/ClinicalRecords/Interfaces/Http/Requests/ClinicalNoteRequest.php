<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only of a new evolution or addendum (date, text, appointment_id): the rules of
 * RN-PRO-001 and 002 are checked by the domain, all at once (RN-GER-008).
 */
class ClinicalNoteRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'string', 'max:30'],
            'text' => ['nullable', 'string', 'max:20000'],
            'appointment_id' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function text(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : null;
    }
}
