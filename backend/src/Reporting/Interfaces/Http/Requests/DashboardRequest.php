<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape only of the filter of the dashboard: `professional`, an id or "all". */
final class DashboardRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['professional' => ['nullable', 'string', 'max:100']];
    }

    public function professional(): ?string
    {
        $professional = $this->query('professional');

        return is_string($professional) ? $professional : null;
    }
}
