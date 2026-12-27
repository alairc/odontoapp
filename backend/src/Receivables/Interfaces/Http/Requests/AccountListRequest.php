<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Receivables\Application\Accounts\AccountFilters;

/**
 * Shape only of the filters of the list of accounts, from the query string
 * (status, period, from, to, patient_id, number, price_table_id,
 * responsible_id, q, page): their rules are checked by the use case.
 */
final class AccountListRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'max:30'],
            'period' => ['nullable', 'string', 'max:30'],
            'from' => ['nullable', 'string', 'max:30'],
            'to' => ['nullable', 'string', 'max:30'],
            'patient_id' => ['nullable', 'string', 'max:100'],
            'number' => ['nullable', 'string', 'max:30'],
            'price_table_id' => ['nullable', 'string', 'max:100'],
            'responsible_id' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function filters(): AccountFilters
    {
        $text = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;

        return new AccountFilters(
            $text('status'),
            $text('period'),
            $text('from'),
            $text('to'),
            $text('patient_id'),
            $text('number'),
            $text('price_table_id'),
            $text('responsible_id'),
            $text('q'),
            $this->query('page') === null ? 1 : $this->integer('page'),
        );
    }
}
