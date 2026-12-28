<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The patients of the current clinic, for other modules (rule 1, T-155): an
 * appointment needs an active patient of the clinic (RN-AGE-011), and the
 * agenda shows the patient's name (RN-AGE-044) but not a removed patient's
 * appointments (RN-AGE-043), and searches its appointments by name (RN-AGE-045);
 * the waiting list shows whom to call (RN-AGE-051) and leaves out removed
 * patients (RN-AGE-053); the Catalog removes a price table only when no
 * patient has it (RN-CAT-014); a receipt is made out to the patient, or to
 * the guardian of a minor (RN-FIN-016).
 */
interface ClinicPatients
{
    /** The patient belongs to the current clinic and was not removed (RN-PAC-030). */
    public function isActivePatient(Uuid $patientId): bool;

    /**
     * The names of the given patients that belong to the current clinic and
     * were not removed; the others are left out (RN-AGE-043).
     *
     * @param  list<Uuid>  $patientIds
     * @return array<string, string> patient id => name
     */
    public function activeNames(array $patientIds): array;

    /**
     * The active patients of the current clinic whose name contains the text,
     * without accents or case, as the search of patients (RN-PAC-020), by name;
     * at most `limit` of them.
     *
     * @return array<string, string> patient id => name
     */
    public function withNameContaining(string $text, int $limit): array;

    /**
     * The name and a phone to call (the mobile, or else the phone, digits only)
     * of the given patients that belong to the current clinic and were not
     * removed; the others are left out (RN-AGE-053).
     *
     * @param  list<Uuid>  $patientIds
     * @return array<string, array{name: string, phone: string|null}> patient id => contact
     */
    public function activeContacts(array $patientIds): array;

    /**
     * The name, masked CPF and mobile (digits only) of the given patients that
     * belong to the current clinic and were not removed, for the lines of the
     * overdue report (RN-REL-011, ADR-0018); the others are left out.
     *
     * @param  list<Uuid>  $patientIds
     * @return array<string, array{name: string, masked_cpf: string|null, mobile: string|null}> patient id => contact
     */
    public function activeReportContacts(array $patientIds): array;

    /**
     * The name and e-mail of an active patient of the current clinic, or null
     * for a removed one or another clinic's (RN-PRO-018).
     *
     * @return array{name: string, email: string|null}|null
     */
    public function activeEmailContact(Uuid $patientId): ?array;

    /**
     * Whether a patient of the current clinic has this price table as insurance,
     * removed patients included: their record keeps it (RN-PAC-008, RN-CAT-014).
     */
    public function anyWithPriceTable(Uuid $tableId): bool;

    /**
     * Who a receipt is made out to (RN-FIN-016, D-088): the active patient's
     * name and CPF, and, while under 18 on the day given, the legal guardian's
     * name and CPF the record has (RN-PAC-011). CPFs come formatted; a field
     * the record lacks is null. Null for a removed patient or another clinic's.
     *
     * @return array{name: string, cpf: string|null, minor: bool, guardian_name: string|null, guardian_cpf: string|null}|null
     */
    public function receiptPayer(Uuid $patientId, DateTimeImmutable $today): ?array;
}
