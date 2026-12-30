<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Reporting\Application\SavedFilters\SavedFilterInput;

/**
 * Shape only of a saved filter (RN-REL-026): the report, the name, the
 * orientation, the relative period and the filters by the names the report's
 * route takes; the use case checks their rules.
 */
final class SavedFilterRequest extends FormRequest
{
    private const array TEXTS = ['from', 'to', 'responsible', 'price_table_id', 'payment_method', 'professional_id', 'insurance'];

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...array_fill_keys([...self::TEXTS, 'report', 'period', 'orientation'], ['nullable', 'string', 'max:100']),
            'name' => ['nullable', 'string', 'max:500'],
            'months' => ['nullable', 'integer'],
        ];
    }

    public function report(): ?string
    {
        return $this->text('report');
    }

    public function savedFilter(): SavedFilterInput
    {
        $values = array_filter(array_combine(self::TEXTS, array_map($this->text(...), self::TEXTS)), is_string(...));

        if ($this->filled('months')) {
            $values['months'] = $this->integer('months');
        }

        return new SavedFilterInput($this->text('name'), $values, $this->text('period'), $this->text('orientation'));
    }

    private function text(string $field): ?string
    {
        $value = $this->input($field);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
