<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Contracts\Accounts;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The accounts as the backoffice manages them (ADR-0016 §6, RN-BKO-020 to
 * RN-BKO-022). Every write is a use case of Clinics that asks for the operator
 * (#[RequiresOperator]); the reads cross accounts through a view that only the
 * backoffice role may read (T-099, T-100), so from the application they fail.
 */
interface ClinicAccounts
{
    /**
     * @return Uuid the new clinic_id
     *
     * @throws DomainException VALIDATION_FAILED, CLINIC_DOCUMENT_IN_USE, OPERATOR_REQUIRED
     */
    public function register(ContractorData $contractor, ProfileData $profile): Uuid;

    /**
     * @throws DomainException VALIDATION_FAILED, CLINIC_NOT_FOUND, VERSION_CONFLICT, OPERATOR_REQUIRED
     */
    public function updateProfile(Uuid $clinicId, ProfileData $profile): void;

    /**
     * @throws DomainException VALIDATION_FAILED, CLINIC_NOT_FOUND, CLINIC_DOCUMENT_IN_USE, OPERATOR_REQUIRED, STEP_UP_REQUIRED
     */
    public function changeContractor(Uuid $clinicId, ContractorData $contractor, string $reason): void;

    /**
     * Accounts by trade name or legal name (any part, case ignored), or by
     * document (the digits typed, from the start), ordered by trade name.
     *
     * @param  list<Uuid>|null  $onlyClinics  restricts to these accounts (e.g. found by the titular's e-mail)
     */
    public function search(string $term, ?array $onlyClinics, int $page, int $perPage): AccountPage;

    public function find(Uuid $clinicId): ?AccountRecord;

    /** @return list<Uuid> every account, the oldest first */
    public function ids(): array;
}
