<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Controllers;

use OdontoApp\Patients\Application\ListPatients\PatientSummary;
use OdontoApp\Shared\Interfaces\Http\Iso8601;

/** A patient of a list or of the autocomplete, as the API answers it. */
final class PatientSummaryJson
{
    /**
     * @return array{patient_id: string, name: string, masked_cpf: ?string, mobile: ?string, birth_date: ?string, age: ?int, registered_at: string}
     */
    public static function of(PatientSummary $patient): array
    {
        return [
            'patient_id' => $patient->patientId,
            'name' => $patient->name,
            'masked_cpf' => $patient->maskedCpf,
            'mobile' => $patient->mobile,
            'birth_date' => $patient->birthDate,
            'age' => $patient->age,
            'registered_at' => Iso8601::utc($patient->registeredAt),
        ];
    }
}
