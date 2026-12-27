<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFile;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileRepository;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamFileType;
use OdontoApp\ClinicalRecords\Domain\ValueObject\FileName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * clinical.exam_files under RLS: a file of another clinic is never found
 * (ADR-0004), nor a removed one. Rows are inserted or updated, never deleted
 * (RN-PRO-033).
 */
final readonly class PostgresExamFileRepository implements ExamFileRepository
{
    public const string TABLE = 'clinical.exam_files';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): ExamFile
    {
        $row = $this->db->connection()->table(self::TABLE)
            ->where('file_id', $id->value)
            ->whereNull('removed_at')
            ->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('EXAM_FILE_NOT_FOUND', 'Arquivo não encontrado.');
        }

        return self::restore($row);
    }

    public function save(ExamFile $file): void
    {
        $row = [
            'removed_by' => $file->removedBy()?->value,
            'removed_at' => Timestamp::ofNullable($file->removedAt()),
        ];

        if ($file->version() === 0) {
            $this->db->connection()->table(self::TABLE)->insert([
                ...$row,
                'file_id' => $file->id()->value,
                'clinic_id' => $file->clinicId()->value,
                'request_id' => $file->requestId()->value,
                'patient_id' => $file->patientId()->value,
                'type' => $file->type()->value,
                'name' => $file->name()->value,
                'size_bytes' => $file->sizeBytes(),
                'storage_key' => (string) $file->storageKey(),
                'uploaded_by' => $file->uploadedBy()->value,
                'uploaded_at' => Timestamp::of($file->uploadedAt()),
                'version' => 1,
            ]);
        } else {
            $updated = $this->db->connection()->table(self::TABLE)
                ->where('file_id', $file->id()->value)
                ->where('version', $file->version())
                ->update([...$row, 'version' => $file->version() + 1]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }
        }

        $file->markPersisted();
    }

    public function ofRequests(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        $files = [];
        $rows = $this->db->connection()->table(self::TABLE)
            ->whereIn('request_id', array_map(static fn (Uuid $id): string => $id->value, $requestIds))
            ->whereNull('removed_at')
            ->orderBy('uploaded_at')
            ->orderBy('file_id')
            ->get();

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $files[(string) $row->request_id][] = self::restore($row);
        }

        return $files;
    }

    private static function restore(stdClass $row): ExamFile
    {
        return ExamFile::restore(
            new Uuid((string) $row->file_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->request_id),
            new Uuid((string) $row->patient_id),
            ExamFileType::from((string) $row->type),
            new FileName((string) $row->name),
            (int) $row->size_bytes,
            new Uuid((string) $row->uploaded_by),
            Timestamp::parse((string) $row->uploaded_at),
            $row->removed_by === null ? null : new Uuid((string) $row->removed_by),
            $row->removed_at === null ? null : Timestamp::parse((string) $row->removed_at),
            (int) $row->version,
        );
    }
}
