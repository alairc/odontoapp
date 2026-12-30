<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\Port\AccountUsageStore;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsageRecord;

/** subscriptions.account_usage under RLS: one row by clinic. */
final readonly class PostgresAccountUsageStore implements AccountUsageStore
{
    public const string TABLE = 'subscriptions.account_usage';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function save(AccountUsageRecord $usage): void
    {
        $this->db->connection()->table(self::TABLE)->upsert([
            'clinic_id' => $this->tenant->clinicId()->value,
            'patients' => $usage->patients,
            'appointments_in_month' => $usage->appointmentsInMonth,
            'exam_storage_bytes' => $usage->examStorageBytes,
            'counted_at' => Timestamp::of($usage->countedAt),
        ], ['clinic_id']);
    }
}
