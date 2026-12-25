<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Catalog\Domain\Procedures\ProcedureFilter;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The filter of the procedure list (RN-CAT-019): q, group_id, inactive and table_id, whose prices come along. */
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
            'table_id' => ['nullable', 'uuid'],
        ];
    }

    public function filter(): ProcedureFilter
    {
        $q = $this->query('q');
        $group = $this->query('group_id');
        $table = $this->query('table_id');

        return new ProcedureFilter(
            is_string($q) ? $q : null,
            is_string($group) && $group !== '' ? new Uuid($group) : null,
            $this->boolean('inactive'),
            is_string($table) && $table !== '' ? new Uuid($table) : null,
        );
    }
}
