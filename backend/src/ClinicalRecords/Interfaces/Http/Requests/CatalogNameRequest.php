<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only of a catalog name (group or exam): the rules of RN-PRO-020 are
 * checked by the use case (RN-GER-008).
 */
class CatalogNameRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['name' => ['nullable', 'string', 'max:1000']];
    }

    public function name(): ?string
    {
        $value = $this->input('name');

        return is_string($value) ? $value : null;
    }
}
