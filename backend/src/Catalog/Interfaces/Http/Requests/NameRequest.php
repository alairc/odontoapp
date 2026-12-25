<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only of a group or price table name: the rules of RN-CAT-001 and
 * RN-CAT-013 are checked by the use case (RN-GER-008).
 */
class NameRequest extends FormRequest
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
