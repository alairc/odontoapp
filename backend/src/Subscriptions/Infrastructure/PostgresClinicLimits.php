<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Subscriptions\Contracts\Limits\AccountLimits;
use OdontoApp\Subscriptions\Contracts\Limits\ClinicLimits;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionRepository;
use stdClass;

/** The subscription of the clinic, under RLS, with the limits of the version it hired. */
final readonly class PostgresClinicLimits implements ClinicLimits
{
    public const string LIMITS_VIEW = 'subscriptions.plan_version_limits';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function current(): ?AccountLimits
    {
        $row = $this->db->connection()->table(PostgresSubscriptionRepository::TABLE.' as s')
            ->join(self::LIMITS_VIEW.' as l', static fn ($join) => $join->on('l.plan_id', '=', 's.plan_id')->on('l.number', '=', 's.plan_version'))
            ->where('s.clinic_id', $this->tenant->clinicId()->value)
            ->first(['l.max_professionals', 'l.max_users', 'l.max_exam_storage_gb']);

        return $row instanceof stdClass
            ? new AccountLimits($row->max_professionals, $row->max_users, $row->max_exam_storage_gb)
            : null;
    }
}
