<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\ClinicalRecords\Application\Prescriptions\PrescriptionTemplateInput;

/**
 * Shape only of a prescription template: the rules of RN-PRO-040 are checked
 * by the use case, all at once (RN-GER-008).
 */
class PrescriptionTemplateRequest extends FormRequest
{
    private const array FIELDS = ['name', 'use', 'concentration', 'presentation', 'posology', 'description'];

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return array_fill_keys(self::FIELDS, ['nullable', 'string', 'max:5000']);
    }

    public function template(): PrescriptionTemplateInput
    {
        $field = function (string $key): ?string {
            $value = $this->input($key);

            return is_string($value) ? $value : null;
        };

        return new PrescriptionTemplateInput($field('name'), $field('use'), $field('concentration'), $field('presentation'), $field('posology'), $field('description'));
    }
}
