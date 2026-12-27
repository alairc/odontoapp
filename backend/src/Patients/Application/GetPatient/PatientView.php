<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application\GetPatient;

use DateTimeImmutable;
use OdontoApp\Patients\Domain\Patient;

/**
 * The basic data of the patient's record (RN-PAC-023), as the form edits it,
 * plus what is calculated: the age (RN-PAC-006) and the warning of a minor
 * without a legal guardian (RN-PAC-011). The version goes back in the edit.
 * A removed patient is still shown, with removed_at (T-150).
 *
 * @phpstan-type AddressView array{cep: ?string, street: ?string, number: ?string, complement: ?string, district: ?string, city: ?string, state: ?string}
 * @phpstan-type GuardianView array{name: ?string, cpf: ?string, relationship: ?string}
 */
final readonly class PatientView
{
    /**
     * @param  AddressView  $address
     * @param  GuardianView|null  $guardian
     */
    public function __construct(
        public string $patientId,
        public string $name,
        public ?string $cpf,
        public ?string $birthDate,
        public ?int $age,
        public ?string $gender,
        public ?string $maritalStatus,
        public ?string $rg,
        public ?string $profession,
        public ?string $email,
        public ?string $mobile,
        public ?string $phone,
        public ?string $referral,
        public array $address,
        public ?string $referenceDentistId,
        public ?array $guardian,
        public bool $guardianMissing,
        public ?string $priceTableId,
        public ?string $insuranceCard,
        public int $version,
        public DateTimeImmutable $registeredAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $removedAt,
    ) {}

    public static function of(Patient $patient, DateTimeImmutable $today): self
    {
        $data = $patient->data();
        $address = $data->address;
        $guardian = $data->guardian;

        return new self(
            $patient->id()->value,
            $data->name->value,
            $data->cpf?->value,
            $data->birthDate?->value,
            $data->ageOn($today),
            $data->gender?->value,
            $data->maritalStatus?->value,
            $data->rg?->value,
            $data->profession?->value,
            $data->email?->value,
            $data->mobile?->value,
            $data->phone?->value,
            $data->referral?->value,
            [
                'cep' => $address->cep?->value,
                'street' => $address->street?->value,
                'number' => $address->number?->value,
                'complement' => $address->complement?->value,
                'district' => $address->district?->value,
                'city' => $address->city?->value,
                'state' => $address->state?->value,
            ],
            $data->referenceDentistId?->value,
            $guardian === null ? null : [
                'name' => $guardian->name?->value,
                'cpf' => $guardian->cpf?->value,
                'relationship' => $guardian->relationship?->value,
            ],
            $data->guardianMissingOn($today),
            $data->priceTableId?->value,
            $data->insuranceCard?->value,
            $patient->version(),
            $patient->registeredAt(),
            $patient->updatedAt(),
            $patient->removedAt(),
        );
    }
}
