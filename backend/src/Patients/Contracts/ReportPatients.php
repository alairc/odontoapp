<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Contracts;

use DateTimeImmutable;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The active patients of the current clinic for the reports (RN-REL-011,
 * RN-REL-021, ADR-0018), read only: never the CPF. A removed patient is in no
 * report of patients (RN-PAC-030).
 *
 * @phpstan-type BirthdayRow array{patient_id: string, name: string, birthday_on: string, turns: int, mobile: string|null, price_table_id: string|null, reference_dentist_id: string|null, minor: bool, guardian_name: string|null}
 */
interface ReportPatients
{
    /**
     * Who has a birthday in the period ("Y-m-d", both ends included, under one
     * year), by day and name. Born on 02-29, the birthday of a year without
     * that day is 02-28. The day of birth itself is no birthday. The guardian
     * comes only for who is under 18 today (RN-PAC-011).
     *
     * @param  Uuid|null  $priceTableId  only the patients of this insurance table
     * @param  bool  $particular  only the patients without insurance (RN-PAC-008)
     * @return array{total: int, rows: list<BirthdayRow>}
     */
    public function birthdays(
        string $from,
        string $to,
        DateTimeImmutable $today,
        ?Uuid $referenceDentistId,
        ?Uuid $priceTableId,
        bool $particular,
        int $limit,
        int $offset,
    ): array;

    /**
     * The name and mobile of the given patients; removed ones and another
     * clinic's are left out.
     *
     * @param  list<Uuid>  $patientIds
     * @return array<string, array{name: string, mobile: string|null}> by patient id
     */
    public function contacts(array $patientIds): array;
}
