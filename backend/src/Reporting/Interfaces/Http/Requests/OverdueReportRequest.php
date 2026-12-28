<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Reporting\Application\Financial\OverdueFilters;

/** Shape only of the filters of the report, from the query string; the use case checks their rules. */
final class OverdueReportRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'responsible' => ['nullable', 'string', 'max:100'],
            'price_table_id' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'string', 'max:30'],
            'to' => ['nullable', 'string', 'max:30'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'generation' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function filters(): OverdueFilters
    {
        $text = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;

        return new OverdueFilters(
            $text('responsible'),
            $text('price_table_id'),
            $text('from'),
            $text('to'),
            $this->query('page') === null ? 1 : $this->integer('page'),
            $text('generation'),
        );
    }
}
