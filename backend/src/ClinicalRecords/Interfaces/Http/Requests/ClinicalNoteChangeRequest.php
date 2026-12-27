<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

/**
 * Shape of a correction or annulment: the version the user saw (409 when
 * someone saved first), the reason and, for a correction, date and text.
 */
final class ClinicalNoteChangeRequest extends ClinicalNoteRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
