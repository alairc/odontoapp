<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Shape of an annulment: the version the user saw (409 when someone saved first) and the reason. */
final class AnnulExamRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    public function reason(): ?string
    {
        $value = $this->input('reason');

        return is_string($value) ? $value : null;
    }
}
