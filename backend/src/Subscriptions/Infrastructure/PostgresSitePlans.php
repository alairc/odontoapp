<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\SitePlan;
use OdontoApp\Subscriptions\Contracts\SitePlans;
use stdClass;

/** The site reads the view site_plans, never the tables: a hidden plan cannot leak (RN-ASS-003). */
final readonly class PostgresSitePlans implements SitePlans
{
    public const string VIEW = 'subscriptions.site_plans';

    public function __construct(private DatabaseManager $db) {}

    public function all(): array
    {
        $rows = $this->db->connection()->table(self::VIEW)->orderBy('price_cents')->orderBy('name')->orderBy('plan_id')->get()->all();

        return array_values(array_map(static fn (stdClass $row): SitePlan => new SitePlan(
            new Uuid($row->plan_id),
            $row->name,
            $row->description,
            $row->price_cents,
            $row->billing_period,
            $row->max_professionals,
            $row->max_users,
            $row->max_exam_storage_gb,
            $row->version,
        ), $rows));
    }
}
