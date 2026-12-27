<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\ClinicalRecords\Domain\Documents\IssuedData;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\Prescription;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionItem;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionRepository;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\ChangeReason;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * clinical.prescriptions under RLS: a prescription of another clinic is never
 * found (ADR-0004), nor a removed draft. Rows are inserted or updated, never
 * deleted. The items are a jsonb list, in the order typed.
 */
final readonly class PostgresPrescriptionRepository implements PrescriptionRepository
{
    public const string TABLE = 'clinical.prescriptions';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): Prescription
    {
        $row = $this->db->connection()->table(self::TABLE)
            ->where('prescription_id', $id->value)
            ->whereNull('removed_at')
            ->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('PRESCRIPTION_NOT_FOUND', 'Receita não encontrada.');
        }

        return self::restore($row);
    }

    public function save(Prescription $prescription): void
    {
        $issued = $prescription->issued();
        $row = [
            'professional_id' => $prescription->professionalId()->value,
            'items' => json_encode(array_map(static fn (PrescriptionItem $item): array => $item->toArray(), $prescription->items()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'guidance' => $prescription->guidance()?->value,
            'updated_by' => $prescription->updatedBy()->value,
            'updated_at' => Timestamp::of($prescription->updatedAt()),
            'issued_at' => Timestamp::ofNullable($prescription->issuedAt()),
            'issued_data' => $issued === null ? null : json_encode($issued->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'annulled_by' => $prescription->annulledBy()?->value,
            'annulled_at' => Timestamp::ofNullable($prescription->annulledAt()),
            'annul_reason' => $prescription->annulReason()?->value,
            'removed_by' => $prescription->removedBy()?->value,
            'removed_at' => Timestamp::ofNullable($prescription->removedAt()),
        ];

        if ($prescription->version() === 0) {
            $this->db->connection()->table(self::TABLE)->insert([
                ...$row,
                'prescription_id' => $prescription->id()->value,
                'clinic_id' => $prescription->clinicId()->value,
                'patient_id' => $prescription->patientId()->value,
                'created_by' => $prescription->createdBy()->value,
                'created_at' => Timestamp::of($prescription->createdAt()),
                'version' => 1,
            ]);
        } else {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('prescription_id', $prescription->id()->value)
                ->where('version', $prescription->version())
                ->update([...$row, 'version' => $prescription->version() + 1]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }
        }

        $prescription->markPersisted();
    }

    public function ofPatient(Uuid $patientId): array
    {
        $rows = $this->db->connection()->table(self::TABLE)
            ->where('patient_id', $patientId->value)
            ->whereNull('removed_at')
            ->orderByDesc('created_at')
            ->orderByDesc('prescription_id')
            ->get();

        $prescriptions = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $prescriptions[] = self::restore($row);
        }

        return $prescriptions;
    }

    private static function restore(stdClass $row): Prescription
    {
        $issued = null;

        if ($row->issued_data !== null) {
            /** @var array<array-key, mixed> $data */
            $data = json_decode((string) $row->issued_data, true, 4, JSON_THROW_ON_ERROR);
            $issued = IssuedData::fromArray($data);
        }

        /** @var list<array<string, string|null>> $items */
        $items = json_decode((string) $row->items, true, 4, JSON_THROW_ON_ERROR);

        return Prescription::restore(
            new Uuid((string) $row->prescription_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->patient_id),
            new Uuid((string) $row->professional_id),
            array_map(static fn (array $item): PrescriptionItem => new PrescriptionItem(
                PrescriptionText::medication((string) $item['medication']),
                PrescriptionText::optionalLine($item['concentration'] ?? null),
                PrescriptionText::optionalLine($item['presentation'] ?? null),
                PrescriptionText::optionalText($item['posology'] ?? null),
                PrescriptionUse::from((string) $item['use']),
            ), $items),
            $row->guidance === null ? null : PrescriptionText::guidance((string) $row->guidance),
            new Uuid((string) $row->created_by),
            Timestamp::parse((string) $row->created_at),
            new Uuid((string) $row->updated_by),
            Timestamp::parse((string) $row->updated_at),
            $row->issued_at === null ? null : Timestamp::parse((string) $row->issued_at),
            $issued,
            $row->annulled_by === null ? null : new Uuid((string) $row->annulled_by),
            $row->annulled_at === null ? null : Timestamp::parse((string) $row->annulled_at),
            $row->annul_reason === null ? null : new ChangeReason((string) $row->annul_reason),
            $row->removed_by === null ? null : new Uuid((string) $row->removed_by),
            $row->removed_at === null ? null : Timestamp::parse((string) $row->removed_at),
            (int) $row->version,
        );
    }
}
