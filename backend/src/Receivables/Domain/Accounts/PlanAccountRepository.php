<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The accounts of the current clinic's approved plans (ADR-0004). */
interface PlanAccountRepository
{
    /** The account of a plan; null while the plan is not approved, or for another clinic's. */
    public function find(Uuid $planId): ?PlanAccount;

    /**
     * The accounts of a patient of the current clinic, by approval date and number.
     *
     * @return list<PlanAccount>
     */
    public function ofPatient(Uuid $patientId): array;

    /**
     * Stores a new account, or the changes to a stored one, with its
     * installments and payments.
     *
     * @throws DomainException VERSION_CONFLICT when someone saved first
     */
    public function save(PlanAccount $account): void;

    /**
     * Leaves the accounts of a removed patient out of the lists (RN-PAC-030,
     * RN-FIN-023); they stay stored.
     */
    public function markPatientRemoved(Uuid $patientId): void;
}
