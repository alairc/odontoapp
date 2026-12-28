<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OdontoApp\Reporting\Application\Patients\PatientReportFilters;

/**
 * Shape only of the filters of the reports of patients, from the query string
 * (from, to, professional_id, insurance, months, page, generation): their rules are
 * checked by the use case.
 */
final class PatientReportRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'string', 'max:30'],
            'to' => ['nullable', 'string', 'max:30'],
            'professional_id' => ['nullable', 'string', 'max:100'],
            'insurance' => ['nullable', 'string', 'max:100'],
            'months' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'generation' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function filters(): PatientReportFilters
    {
        $text = fn (string $key): ?string => is_string($this->query($key)) ? $this->query($key) : null;

        return new PatientReportFilters(
            $text('from'),
            $text('to'),
            $text('professional_id'),
            $text('insurance'),
            $this->query('months') === null ? null : $this->integer('months'),
            $this->query('page') === null ? 1 : $this->integer('page'),
            $text('generation'),
        );
    }
}
