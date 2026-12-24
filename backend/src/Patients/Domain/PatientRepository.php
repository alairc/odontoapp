<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Domain;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Cpf;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** Patients of the current clinic: RLS hides every other account (ADR-0004). */
interface PatientRepository
{
    /**
     * @throws DomainException VALIDATION_FAILED with PATIENT_CPF_DUPLICATED when another patient of the clinic has the CPF
     */
    public function add(Patient $patient): void;

    /**
     * @throws DomainException VALIDATION_FAILED with PATIENT_CPF_DUPLICATED, or VERSION_CONFLICT when another write came first
     */
    public function save(Patient $patient): void;

    /**
     * A removed patient is found too: its record stays readable (T-150).
     *
     * @throws DomainException PATIENT_NOT_FOUND
     */
    public function get(Uuid $id): Patient;

    /** The patient of the clinic who has this CPF, if any (RN-PAC-003); a removed patient frees the CPF (T-149). */
    public function findByCpf(Cpf $cpf): ?Patient;
}
