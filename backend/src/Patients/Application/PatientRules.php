<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Application;

use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Domain\PatientRepository;
use OdontoApp\Patients\Domain\ValueObject\PatientData;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The patient's data as typed, plus the rules that look outside the form: the
 * CPF is not another patient's in the clinic (RN-PAC-003, naming who has it) and
 * the reference dentist is an active professional of the clinic (RN-PAC-009);
 * the insurance is an active price table of the clinic, or the one the patient
 * already has, even if inactivated since; choosing the Particular table makes
 * the patient Particular (RN-PAC-008, RN-CAT-014).
 * Every broken field comes back at once (RN-GER-008).
 *
 * @phpstan-import-type PatientInput from PatientData
 */
final readonly class PatientRules
{
    public function __construct(
        private PatientRepository $patients,
        private ClinicProfessionals $professionals,
        private PriceTables $priceTables,
        private Clock $clock,
    ) {}

    /**
     * @param  PatientInput  $input
     * @param  Uuid|null  $patientId  the patient being edited, whose own CPF is no conflict
     * @param  Uuid|null  $currentTable  the insurance table the patient has, kept even if inactive
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function validate(array $input, ?Uuid $patientId = null, ?Uuid $currentTable = null): PatientData
    {
        $violations = new Violations;
        $data = $violations->collectAll(fn (): PatientData => PatientData::fromInput($input, $this->clock->today()));

        $cpf = self::parsed(static fn (): Cpf => new Cpf((string) ($input['cpf'] ?? '')));
        $owner = $cpf === null ? null : $this->patients->findByCpf($cpf);

        if ($owner !== null && ($patientId === null || ! $owner->id()->equals($patientId))) {
            $violations->add(new Violation('PATIENT_CPF_DUPLICATED', "Este CPF já é do paciente {$owner->data()->name->value}.", 'cpf'));
        }

        $dentist = self::parsed(static fn (): Uuid => new Uuid((string) ($input['reference_dentist_id'] ?? '')));

        if ($dentist !== null && ! $this->professionals->isActiveProfessional($dentist)) {
            $violations->add(new Violation('REFERENCE_DENTIST_INVALID', 'Escolha um profissional da clínica.', 'reference_dentist_id'));
        }

        $tableId = self::parsed(static fn (): Uuid => new Uuid((string) ($input['price_table_id'] ?? '')));
        $table = $tableId === null ? null : $this->priceTables->table($tableId);

        if ($tableId !== null && $table === null) {
            $violations->add(new Violation('PRICE_TABLE_INVALID', 'Escolha uma tabela de convênio da clínica.', 'price_table_id'));
        }

        if ($table !== null && ! $table['active'] && ! ($currentTable?->equals($tableId) ?? false)) {
            $violations->add(new Violation('PRICE_TABLE_INACTIVE', 'Esta tabela de preço está inativa. Escolha uma tabela ativa.', 'price_table_id'));
        }

        $violations->throwIfAny();

        /** @var PatientData $data */
        return $table !== null && $table['particular'] ? $data->particular() : $data;
    }

    /**
     * The value object when the input is valid; null otherwise (its error is already among the violations of the form).
     *
     * @template T
     *
     * @param  callable(): T  $factory
     * @return T|null
     */
    private static function parsed(callable $factory): mixed
    {
        try {
            return $factory();
        } catch (DomainException $error) {
            if ($error->kind !== ErrorKind::BusinessRule) {
                throw $error;
            }

            return null;
        }
    }
}
