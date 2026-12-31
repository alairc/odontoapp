<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsage;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountUsageRecord;
use stdClass;

/** AccountUsage through the view across accounts (T-100). */
final readonly class PostgresAccountUsage implements AccountUsage
{
    public const string VIEW = 'subscriptions.backoffice_usage';

    public function __construct(private DatabaseManager $db) {}

    public function of(array $clinicIds): array
    {
        $rows = $this->db->connection()->table(self::VIEW)
            ->whereIn('clinic_id', array_map(static fn (Uuid $id): string => $id->value, $clinicIds))
            ->get();
        $usage = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $usage[$row->clinic_id] = new AccountUsageRecord($row->patients, $row->appointments_in_month, $row->exam_storage_bytes, Timestamp::parse($row->counted_at));
        }

        return $usage;
    }
}
