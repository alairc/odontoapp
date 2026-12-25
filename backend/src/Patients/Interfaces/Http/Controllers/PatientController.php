<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Interfaces\Http\Controllers;

use Illuminate\Http\JsonResponse;
use OdontoApp\Patients\Application\GetPatient\GetPatient;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Interfaces\Http\Iso8601;

/** GET /api/v1/patients/{patient}: the basic data of a patient of the clinic (RN-PAC-023). */
final readonly class PatientController
{
    public function __construct(private GetPatient $getPatient) {}

    public function __invoke(string $patient): JsonResponse
    {
        $view = $this->getPatient->handle(new Uuid($patient));

        return new JsonResponse(['data' => [
            'patient_id' => $view->patientId,
            'name' => $view->name,
            'cpf' => $view->cpf,
            'birth_date' => $view->birthDate,
            'age' => $view->age,
            'gender' => $view->gender,
            'marital_status' => $view->maritalStatus,
            'rg' => $view->rg,
            'profession' => $view->profession,
            'email' => $view->email,
            'mobile' => $view->mobile,
            'phone' => $view->phone,
            'referral' => $view->referral,
            'address' => $view->address,
            'reference_dentist_id' => $view->referenceDentistId,
            'guardian' => $view->guardian,
            'guardian_missing' => $view->guardianMissing,
            'price_table_id' => $view->priceTableId,
            'insurance_card' => $view->insuranceCard,
            'version' => $view->version,
            'registered_at' => Iso8601::utc($view->registeredAt),
            'updated_at' => Iso8601::utc($view->updatedAt),
            'removed_at' => $view->removedAt === null ? null : Iso8601::utc($view->removedAt),
        ]]);
    }
}
