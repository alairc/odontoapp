<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Interfaces\Http\Requests;

/** A change of a catalog exam: its name and whether it is active (RN-PRO-020). */
final class CatalogExamChangeRequest extends VersionedNameRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'active' => ['required', 'boolean'],
        ];
    }

    public function active(): bool
    {
        return $this->boolean('active');
    }
}
