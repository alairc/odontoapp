<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Catalog\Application\ProcedureInput;

/**
 * Shape only of a new procedure: the rules of RN-CAT-002 are checked by the
 * use case, every problem at once (RN-GER-008).
 */
class ProcedureRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'group_id' => ['nullable', 'string', 'max:100'],
            'name' => ['nullable', 'string', 'max:1000'],
            'code' => ['nullable', 'string', 'max:1000'],
            'tuss_code' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function procedure(): ProcedureInput
    {
        return new ProcedureInput($this->text('group_id'), $this->text('name'), $this->text('code'), $this->text('tuss_code'));
    }

    protected function text(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : null;
    }
}
