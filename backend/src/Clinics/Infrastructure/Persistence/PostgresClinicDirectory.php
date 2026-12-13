<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Infrastructure\Persistence;

use DateTimeZone;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Clinics\Contracts\ClinicSummary;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Reads the summary through clinics.clinic_summary(), a SECURITY DEFINER function
 * that returns only the ID, trade name and time zone of one account (ADR-0004 §5,
 * T-069). It works outside any tenant, as a login needs.
 */
final readonly class PostgresClinicDirectory implements ClinicDirectory
{
    public function __construct(private DatabaseManager $db) {}

    public function find(Uuid $clinicId): ?ClinicSummary
    {
        $row = $this->db->connection()->selectOne(
            'select clinic_id, trade_name, time_zone from clinics.clinic_summary(?::uuid)',
            [$clinicId->value],
        );

        if ($row === null) {
            return null;
        }

        return new ClinicSummary(new Uuid($row->clinic_id), $row->trade_name, new DateTimeZone($row->time_zone));
    }
}
