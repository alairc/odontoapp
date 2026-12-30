<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\Port\AccountStandings;
use OdontoApp\Subscriptions\Domain\Account\AccountStanding;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use stdClass;

/** One read by key, under RLS: it runs on every authenticated request (ADR-0013). */
final readonly class PostgresAccountStandings implements AccountStandings
{
    private const string SQL = <<<'SQL'
        SELECT s.trial_ends_on,
               (SELECT min(i.due_on) FROM subscriptions.invoices i WHERE i.clinic_id = c.clinic_id AND i.status = 'open') AS oldest_due_on,
               (SELECT max(a.suspended_at) FROM subscriptions.account_suspensions a WHERE a.clinic_id = c.clinic_id) AS last_suspended_at,
               EXISTS (SELECT 1 FROM subscriptions.account_suspensions a WHERE a.clinic_id = c.clinic_id AND a.lifted_at IS NULL) AS suspended
          FROM (SELECT ?::uuid AS clinic_id) c
          LEFT JOIN subscriptions.subscriptions s ON s.clinic_id = c.clinic_id
        SQL;

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    public function current(): AccountStanding
    {
        /** @var stdClass $row */
        $row = $this->db->connection()->selectOne(self::SQL, [$this->tenant->clinicId()->value]);

        return new AccountStanding(
            TrialPeriod::day($this->clock->inTimeZone($this->tenant->timeZone())->now()),
            Timestamp::parseNullable($row->trial_ends_on),
            Timestamp::parseNullable($row->oldest_due_on),
            $row->suspended,
            Timestamp::parseNullable($row->last_suspended_at),
        );
    }
}
