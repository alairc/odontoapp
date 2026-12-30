<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Subscriptions\Application\Port\HiredPlan;
use OdontoApp\Subscriptions\Application\Port\HiredPlans;
use stdClass;

/** The view shows only the plan of the current clinic (RN-ASS-072). */
final readonly class PostgresHiredPlans implements HiredPlans
{
    public const string VIEW = 'subscriptions.hired_plan_versions';

    public function __construct(private DatabaseManager $db) {}

    public function version(int $number): HiredPlan
    {
        /** @var stdClass $row */
        $row = $this->db->connection()->table(self::VIEW)->where('number', $number)->sole();

        return new HiredPlan($row->name, $row->price_cents, $row->billing_period);
    }
}
