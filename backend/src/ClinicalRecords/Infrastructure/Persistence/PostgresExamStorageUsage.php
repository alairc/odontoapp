<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageQuota;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamStorageUsage;
use OdontoApp\Shared\Application\Tenancy\TenantContext;

/**
 * clinical.exam_storage_usage under RLS: one row per clinic, created on the
 * first upload and locked (SELECT … FOR UPDATE) by each reservation, so that
 * uploads at the same time count one after the other (ADR-0017 §2).
 */
final readonly class PostgresExamStorageUsage implements ExamStorageUsage
{
    public const string TABLE = 'clinical.exam_storage_usage';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function usedBytes(): int
    {
        return (int) $this->db->connection()->table(self::TABLE)->value('used_bytes');
    }

    public function reserve(ExamStorageQuota $quota, int $bytes): void
    {
        $connection = $this->db->connection();
        $connection->table(self::TABLE)->insertOrIgnore(['clinic_id' => $this->tenant->clinicId()->value, 'used_bytes' => 0]);
        $used = (int) $connection->table(self::TABLE)->lockForUpdate()->value('used_bytes');

        $quota->assertFits($used, $bytes);

        $connection->table(self::TABLE)->update(['used_bytes' => $used + $bytes]);
    }
}
