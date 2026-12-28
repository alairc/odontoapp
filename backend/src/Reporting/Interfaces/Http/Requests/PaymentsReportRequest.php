<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Reporting\Application\Financial\PaymentsFilters;

/** Shape only of the filters of the report, from the query string; the use case checks their rules. */
final class PaymentsReportRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'string', 'max:30'],
            'to' => ['nullable', 'string', 'max:30'],
            'payment_method' => ['nullable', 'string', 'max:30'],
            'responsible' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'generation' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function filters(): PaymentsFilters
    {
        $text = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;

        return new PaymentsFilters(
            $text('from'),
            $text('to'),
            $text('payment_method'),
            $text('responsible'),
            $this->query('page') === null ? 1 : $this->integer('page'),
            $text('generation'),
        );
    }
}
