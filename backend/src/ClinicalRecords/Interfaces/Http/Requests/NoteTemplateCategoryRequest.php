<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only of a template category (name, phrases): the rules of RN-PRO-003
 * are checked by the use case, all at once (RN-GER-008).
 */
class NoteTemplateCategoryRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:1000'],
            'phrases' => ['nullable', 'array', 'max:1000'],
            'phrases.*' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function name(): ?string
    {
        $value = $this->input('name');

        return is_string($value) ? $value : null;
    }

    /**
     * @return list<mixed>
     */
    public function phrases(): array
    {
        $value = $this->input('phrases');

        return is_array($value) ? array_values($value) : [];
    }
}
