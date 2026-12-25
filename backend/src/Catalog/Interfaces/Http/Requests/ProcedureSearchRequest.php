<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Catalog\Domain\Procedures\ProcedureFilter;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The filter of the procedure list (RN-CAT-019): q, group_id and inactive. */
final class ProcedureSearchRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'group_id' => ['nullable', 'uuid'],
            'inactive' => ['nullable', 'boolean'],
        ];
    }

    public function filter(): ProcedureFilter
    {
        $q = $this->query('q');
        $group = $this->query('group_id');

        return new ProcedureFilter(
            is_string($q) ? $q : null,
            is_string($group) && $group !== '' ? new Uuid($group) : null,
            $this->boolean('inactive'),
        );
    }
}
