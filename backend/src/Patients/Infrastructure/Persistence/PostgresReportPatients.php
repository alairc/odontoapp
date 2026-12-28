<?php

declare(strict_types=1);

namespace OdontoApp\Patients\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Patients\Contracts\ReportPatients;
use OdontoApp\Patients\Domain\ValueObject\BirthDate;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/**
 * patients.patients under RLS (ADR-0004), through bindings only (S-03). Adding
 * whole years to 02-29 gives 02-28 in PostgreSQL when the year has no such day.
 */
final readonly class PostgresReportPatients implements ReportPatients
{
    private const string BIRTHDAYS = <<<'SQL'
        FROM (
            SELECT p.*, y.year - CAST(EXTRACT(YEAR FROM p.birth_date) AS integer) AS turns,
                CAST(p.birth_date + make_interval(years => y.year - CAST(EXTRACT(YEAR FROM p.birth_date) AS integer)) AS date) AS birthday_on
            FROM patients.patients p
            CROSS JOIN generate_series(
                CAST(EXTRACT(YEAR FROM CAST(? AS date)) AS integer),
                CAST(EXTRACT(YEAR FROM CAST(? AS date)) AS integer)
            ) AS y(year)
            WHERE p.removed_at IS NULL AND p.birth_date IS NOT NULL
                AND (CAST(? AS uuid) IS NULL OR p.reference_dentist_id = CAST(? AS uuid))
                AND (CAST(? AS uuid) IS NULL OR p.price_table_id = CAST(? AS uuid))
                AND (CAST(? AS boolean) IS NOT TRUE OR p.price_table_id IS NULL)
        ) b
        WHERE b.turns > 0 AND b.birthday_on BETWEEN CAST(? AS date) AND CAST(? AS date)
        SQL;

    public function __construct(private DatabaseManager $db) {}

    public function birthdays(
        string $from,
        string $to,
        DateTimeImmutable $today,
        ?Uuid $referenceDentistId,
        ?Uuid $priceTableId,
        bool $particular,
        int $limit,
        int $offset,
    ): array {
        $bindings = [
            $from, $to,
            $referenceDentistId?->value, $referenceDentistId?->value,
            $priceTableId?->value, $priceTableId?->value,
            $particular ? 'true' : 'false',
            $from, $to,
        ];
        $connection = $this->db->connection();
        $total = $connection->select('SELECT COUNT(*) AS total '.self::BIRTHDAYS, $bindings)[0] ?? null;
        $rows = $connection->select(
            'SELECT b.patient_id, b.name, b.birth_date, b.birthday_on, b.turns, b.mobile, b.price_table_id, b.reference_dentist_id, b.guardian_name '
                .self::BIRTHDAYS.' ORDER BY b.birthday_on, b.name, b.patient_id LIMIT ? OFFSET ?',
            [...$bindings, $limit, $offset],
        );

        return [
            'total' => $total instanceof stdClass ? (int) $total->total : 0,
            'rows' => array_values(array_map(static function (stdClass $row) use ($today): array {
                $minor = (new BirthDate((string) $row->birth_date, $today))->isMinorOn($today);

                return [
                    'patient_id' => (string) $row->patient_id,
                    'name' => (string) $row->name,
                    'birthday_on' => (string) $row->birthday_on,
                    'turns' => (int) $row->turns,
                    'mobile' => self::text($row->mobile),
                    'price_table_id' => self::text($row->price_table_id),
                    'reference_dentist_id' => self::text($row->reference_dentist_id),
                    'minor' => $minor,
                    'guardian_name' => $minor ? self::text($row->guardian_name) : null,
                ];
            }, $rows)),
        ];
    }

    public function contacts(array $patientIds): array
    {
        $contacts = [];

        foreach ($this->db->connection()->select(
            'SELECT patient_id, name, mobile FROM patients.patients WHERE removed_at IS NULL AND patient_id = ANY(CAST(? AS uuid[]))',
            ['{'.implode(',', array_map(static fn (Uuid $id): string => $id->value, $patientIds)).'}'],
        ) as $row) {
            /** @var stdClass $row */
            $contacts[(string) $row->patient_id] = ['name' => (string) $row->name, 'mobile' => self::text($row->mobile)];
        }

        return $contacts;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
