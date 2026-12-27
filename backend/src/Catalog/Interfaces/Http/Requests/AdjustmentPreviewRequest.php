<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only of an adjustment preview (RN-CAT-018): the percentage, and a
 * group or procedures chosen one by one; the rules are the use case's.
 */
final class AdjustmentPreviewRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'percent' => ['nullable', 'max:20'],
            'group_id' => ['nullable', 'string', 'max:100'],
            'procedure_ids' => ['nullable', 'array', 'max:2000'],
            'procedure_ids.*' => ['string', 'max:100'],
            'inactive' => ['nullable', 'boolean'],
        ];
    }

    public function percent(): ?string
    {
        return AdjustmentRequest::percentOf($this->input('percent'));
    }

    public function groupId(): ?string
    {
        $value = $this->input('group_id');

        return is_string($value) ? $value : null;
    }

    /**
     * @return list<string>
     */
    public function procedureIds(): array
    {
        $ids = $this->input('procedure_ids');

        return is_array($ids) ? array_values(array_map(strval(...), array_filter($ids, is_string(...)))) : [];
    }

    public function withInactive(): bool
    {
        return $this->boolean('inactive');
    }
}
