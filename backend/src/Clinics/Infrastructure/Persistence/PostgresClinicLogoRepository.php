<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Clinics\Domain\Logo\ClinicLogo;
use OdontoApp\Clinics\Domain\Logo\ClinicLogoRepository;
use OdontoApp\Clinics\Domain\Logo\LogoType;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** clinics.clinic_logos under RLS: the logo of another clinic is never found (ADR-0004). */
final readonly class PostgresClinicLogoRepository implements ClinicLogoRepository
{
    public const string TABLE = 'clinics.clinic_logos';

    public function __construct(private DatabaseManager $db) {}

    public function find(Uuid $clinicId): ?ClinicLogo
    {
        $row = $this->db->connection()->table(self::TABLE)->where('clinic_id', $clinicId->value)->first();

        return $row instanceof stdClass ? self::restore($row) : null;
    }

    public function findForUpdate(Uuid $clinicId): ?ClinicLogo
    {
        // The clinic row always exists, the logo row may not: locking the clinic serializes the first logo too.
        $this->db->connection()->table(PostgresClinicRepository::TABLE)->where('clinic_id', $clinicId->value)->lockForUpdate()->value('clinic_id');

        return $this->find($clinicId);
    }

    public function replace(ClinicLogo $logo): void
    {
        $this->db->connection()->table(self::TABLE)->upsert([
            'clinic_id' => $logo->clinicId->value,
            'logo_id' => $logo->id->value,
            'type' => $logo->type->value,
            'size_bytes' => $logo->sizeBytes,
            'uploaded_by' => $logo->uploadedBy->value,
            'uploaded_at' => Timestamp::of($logo->uploadedAt),
        ], ['clinic_id'], ['logo_id', 'type', 'size_bytes', 'uploaded_by', 'uploaded_at']);
    }

    public function remove(Uuid $clinicId): void
    {
        $this->db->connection()->table(self::TABLE)->where('clinic_id', $clinicId->value)->delete();
    }

    private static function restore(stdClass $row): ClinicLogo
    {
        return ClinicLogo::restore(
            new Uuid((string) $row->logo_id),
            new Uuid((string) $row->clinic_id),
            LogoType::from((string) $row->type),
            (int) $row->size_bytes,
            new Uuid((string) $row->uploaded_by),
            Timestamp::parse((string) $row->uploaded_at),
        );
    }
}
