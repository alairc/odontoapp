<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Patients\Domain\Gender;
use OdontoApp\Patients\Domain\MaritalStatus;
use OdontoApp\Patients\Domain\Patient;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Patients\Domain\ValueObject\BirthDate;
use OdontoApp\Patients\Domain\ValueObject\LegalGuardian;
use OdontoApp\Patients\Domain\ValueObject\PatientAddress;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Patients\Domain\ValueObject\PatientName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Cep;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\FreeText;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Phone;
use OdontoApp\Shared\Domain\ValueObject\StateCode;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * patients.patients on the application connection: RLS shows only the patients
 * of the current tenant (ADR-0004), so get() of another account is "not found".
 *
 * A stored record is rebuilt as it was saved: the guardian of a patient who
 * turned 18 stays (RN-PAC-011 only decides what the form keeps when it is typed).
 */
final readonly class PostgresPatientRepository implements PatientRepository
{
    public const string TABLE = 'patients.patients';

    private const string CPF_UNIQUE = 'patients_cpf_unique';

    public function __construct(
        private DatabaseManager $db,
        private Clock $clock,
    ) {}

    public function add(Patient $patient): void
    {
        $registeredAt = Timestamp::of($patient->registeredAt());

        try {
            $this->db->connection()->table(self::TABLE)->insert([
                'patient_id' => $patient->id()->value,
                'clinic_id' => $patient->clinicId()->value,
                ...self::dataColumns($patient->data()),
                'version' => 1,
                'registered_at' => $registeredAt,
                'updated_at' => $registeredAt,
            ]);
        } catch (UniqueConstraintViolationException $error) {
            throw str_contains($error->getMessage(), self::CPF_UNIQUE) ? self::cpfInUse() : $error;
        }

        $patient->markPersisted();
    }

    public function save(Patient $patient): void
    {
        try {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('patient_id', $patient->id()->value)
                ->where('version', $patient->version())
                ->update([
                    ...self::dataColumns($patient->data()),
                    'version' => $patient->version() + 1,
                    'updated_at' => Timestamp::of($patient->updatedAt()),
                    'removed_at' => Timestamp::ofNullable($patient->removedAt()),
                    'removed_by' => $patient->removedBy()?->value,
                ]);
        } catch (UniqueConstraintViolationException $error) {
            throw str_contains($error->getMessage(), self::CPF_UNIQUE) ? self::cpfInUse() : $error;
        }

        if ($updated !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $patient->markPersisted();
    }

    public function get(Uuid $id): Patient
    {
        $row = $this->db->connection()->table(self::TABLE)->where('patient_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('PATIENT_NOT_FOUND', 'Paciente não encontrado.');
        }

        return $this->restore($row);
    }

    public function findByCpf(Cpf $cpf): ?Patient
    {
        $row = $this->db->connection()->table(self::TABLE)->where('cpf', $cpf->value)->whereNull('removed_at')->first();

        return $row instanceof stdClass ? $this->restore($row) : null;
    }

    /**
     * Another write won the race for the CPF after the use case checked it (RN-PAC-003).
     */
    private static function cpfInUse(): DomainException
    {
        return DomainException::businessRule(
            'VALIDATION_FAILED',
            'Há dados inválidos. Corrija os campos indicados.',
            new Violation('PATIENT_CPF_DUPLICATED', 'Já existe um paciente com este CPF nesta clínica.', 'cpf'),
        );
    }

    /**
     * @return array<string, string|null>
     */
    private static function dataColumns(PatientData $data): array
    {
        return [
            'name' => $data->name->value,
            'cpf' => $data->cpf?->value,
            'birth_date' => $data->birthDate?->value,
            'gender' => $data->gender?->value,
            'marital_status' => $data->maritalStatus?->value,
            'rg' => $data->rg?->value,
            'profession' => $data->profession?->value,
            'email' => $data->email?->value,
            'mobile' => $data->mobile?->value,
            'phone' => $data->phone?->value,
            'referral' => $data->referral?->value,
            'cep' => $data->address->cep?->value,
            'street' => $data->address->street?->value,
            'number' => $data->address->number?->value,
            'complement' => $data->address->complement?->value,
            'district' => $data->address->district?->value,
            'city' => $data->address->city?->value,
            'state' => $data->address->state?->value,
            'reference_dentist_id' => $data->referenceDentistId?->value,
            'guardian_name' => $data->guardian?->name?->value,
            'guardian_cpf' => $data->guardian?->cpf?->value,
            'guardian_relationship' => $data->guardian?->relationship?->value,
            'price_table_id' => $data->priceTableId?->value,
            'insurance_card' => $data->insuranceCard?->value,
        ];
    }

    private function restore(stdClass $row): Patient
    {
        $text = static fn (mixed $value, int $max): ?FreeText => $value === null ? null : new FreeText((string) $value, $max);
        $guardian = new LegalGuardian(
            $row->guardian_name === null ? null : new PersonName((string) $row->guardian_name),
            $row->guardian_cpf === null ? null : new Cpf((string) $row->guardian_cpf),
            $text($row->guardian_relationship, 50),
        );

        $data = new PatientData(
            new PatientName((string) $row->name),
            $row->cpf === null ? null : new Cpf((string) $row->cpf),
            $row->birth_date === null ? null : new BirthDate((string) $row->birth_date, $this->clock->today()),
            $row->gender === null ? null : Gender::from((string) $row->gender),
            $row->marital_status === null ? null : MaritalStatus::from((string) $row->marital_status),
            $text($row->rg, 20),
            $text($row->profession, 80),
            $row->email === null ? null : new Email((string) $row->email),
            $row->mobile === null ? null : new Phone((string) $row->mobile),
            $row->phone === null ? null : new Phone((string) $row->phone),
            $text($row->referral, 200),
            new PatientAddress(
                $row->cep === null ? null : new Cep((string) $row->cep),
                $text($row->street, 200),
                $text($row->number, 10),
                $text($row->complement, 100),
                $text($row->district, 50),
                $text($row->city, 100),
                $row->state === null ? null : new StateCode((string) $row->state),
            ),
            $row->reference_dentist_id === null ? null : new Uuid((string) $row->reference_dentist_id),
            $guardian->isEmpty() ? null : $guardian,
            $row->price_table_id === null ? null : new Uuid((string) $row->price_table_id),
            $text($row->insurance_card, PatientData::INSURANCE_CARD_MAX_LENGTH),
        );

        return Patient::restore(
            new Uuid((string) $row->patient_id),
            new Uuid((string) $row->clinic_id),
            $data,
            Timestamp::parse((string) $row->registered_at),
            Timestamp::parse((string) $row->updated_at),
            (int) $row->version,
            Timestamp::parseNullable($row->removed_at === null ? null : (string) $row->removed_at),
            $row->removed_by === null ? null : new Uuid((string) $row->removed_by),
        );
    }
}
