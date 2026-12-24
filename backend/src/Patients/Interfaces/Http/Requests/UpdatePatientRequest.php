<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Requests;

/** The whole record, as in the registration, plus the version the user saw (409 when someone saved first). */
final class UpdatePatientRequest extends PatientRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'version' => ['required', 'integer', 'min:1']];
    }

    public function version(): int
    {
        return $this->integer('version');
    }
}
