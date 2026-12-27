<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Anamnesis;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisRepository;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\AnamnesisSource;
use OdontoApp\ClinicalRecords\Domain\Anamnesis\Questionnaire;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * clinical.anamneses under RLS: another clinic's version is never found
 * (ADR-0004). A version is inserted once; afterwards only its review changes
 * (RN-PRO-012, RN-PRO-014).
 */
final readonly class PostgresAnamnesisRepository implements AnamnesisRepository
{
    public const string TABLE = 'clinical.anamneses';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): Anamnesis
    {
        $row = $this->db->connection()->table(self::TABLE)->where('anamnesis_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('ANAMNESIS_NOT_FOUND', 'Anamnese não encontrada.');
        }

        return self::restore($row);
    }

    public function save(Anamnesis $anamnesis): void
    {
        if ($anamnesis->version() === 0) {
            $this->db->connection()->table(self::TABLE)->insert([
                'anamnesis_id' => $anamnesis->id()->value,
                'clinic_id' => $anamnesis->clinicId()->value,
                'patient_id' => $anamnesis->patientId()->value,
                'questionnaire_version' => $anamnesis->answers()->questionnaire->version,
                'answers' => json_encode((object) $anamnesis->answers()->values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'source' => $anamnesis->source()->value,
                'filled_by' => $anamnesis->filledBy()?->value,
                'filled_at' => Timestamp::of($anamnesis->filledAt()),
                'declared_at' => Timestamp::of($anamnesis->filledAt()),
                'reviewed_by' => $anamnesis->reviewedBy()?->value,
                'reviewed_at' => Timestamp::ofNullable($anamnesis->reviewedAt()),
                'version' => 1,
            ]);
        } else {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('anamnesis_id', $anamnesis->id()->value)
                ->where('version', $anamnesis->version())
                ->update([
                    'reviewed_by' => $anamnesis->reviewedBy()?->value,
                    'reviewed_at' => Timestamp::ofNullable($anamnesis->reviewedAt()),
                    'version' => $anamnesis->version() + 1,
                ]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }
        }

        $anamnesis->markPersisted();
    }

    public function ofPatient(Uuid $patientId): array
    {
        $rows = $this->db->connection()->table(self::TABLE)
            ->where('patient_id', $patientId->value)
            ->orderByDesc('filled_at')
            ->orderByDesc('anamnesis_id')
            ->get();

        $versions = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $versions[] = self::restore($row);
        }

        return $versions;
    }

    public function currentOf(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }

        $rows = $this->db->connection()->table(self::TABLE)
            ->selectRaw('DISTINCT ON (patient_id) *')
            ->whereIn('patient_id', array_values(array_unique(array_map(static fn (Uuid $id): string => $id->value, $patientIds))))
            ->orderBy('patient_id')
            ->orderByDesc('filled_at')
            ->orderByDesc('anamnesis_id')
            ->get();

        $current = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $current[(string) $row->patient_id] = self::restore($row);
        }

        return $current;
    }

    private static function restore(stdClass $row): Anamnesis
    {
        /** @var array<mixed> $answers */
        $answers = json_decode((string) $row->answers, true, 8, JSON_THROW_ON_ERROR);

        return Anamnesis::restore(
            new Uuid((string) $row->anamnesis_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            Questionnaire::version((int) $row->questionnaire_version)->answers($answers),
            AnamnesisSource::from((string) $row->source),
            $row->filled_by === null ? null : new Uuid((string) $row->filled_by),
            Timestamp::parse((string) $row->filled_at),
            $row->reviewed_by === null ? null : new Uuid((string) $row->reviewed_by),
            $row->reviewed_at === null ? null : Timestamp::parse((string) $row->reviewed_at),
            (int) $row->version,
        );
    }
}
