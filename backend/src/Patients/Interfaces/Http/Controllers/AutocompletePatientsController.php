<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Patients\Application\ListPatients\AutocompletePatients;
use OdontoApp\Patients\Interfaces\Http\Requests\PatientSearchRequest;

/** GET /api/v1/patients/autocomplete?q=: up to 10 patients, from 3 characters (RN-PAC-021). */
final readonly class AutocompletePatientsController
{
    public function __construct(private AutocompletePatients $autocomplete) {}

    public function __invoke(PatientSearchRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => array_map(PatientSummaryJson::of(...), $this->autocomplete->handle($request->term()))]);
    }
}
