<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Clinics\Domain\Documents\DocumentSettingsRepository;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/** clinics.clinic_document_settings under RLS (ADR-0004). */
final readonly class PostgresDocumentSettingsRepository implements DocumentSettingsRepository
{
    public const string TABLE = 'clinics.clinic_document_settings';

    public function __construct(private DatabaseManager $db) {}

    public function paperSizeOf(Uuid $clinicId): PaperSize
    {
        $value = $this->db->connection()->table(self::TABLE)->where('clinic_id', $clinicId->value)->value('paper_size');

        return is_string($value) ? PaperSize::from($value) : PaperSize::default();
    }

    public function changePaperSize(Uuid $clinicId, PaperSize $paperSize, Uuid $changedBy, DateTimeImmutable $changedAt): void
    {
        $this->db->connection()->table(self::TABLE)->upsert([
            'clinic_id' => $clinicId->value,
            'paper_size' => $paperSize->value,
            'changed_by' => $changedBy->value,
            'changed_at' => Timestamp::of($changedAt),
        ], ['clinic_id'], ['paper_size', 'changed_by', 'changed_at']);
    }
}
