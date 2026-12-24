<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only of a filled anamnesis (answers, declared): the questions and the
 * declaration are checked by the domain, all at once (RN-GER-008).
 */
class AnamnesisRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'answers' => ['nullable', 'array', 'max:100'],
            'declared' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<mixed>
     */
    public function answers(): array
    {
        $answers = $this->input('answers');

        return is_array($answers) ? $answers : [];
    }

    public function declared(): bool
    {
        return $this->boolean('declared');
    }
}
