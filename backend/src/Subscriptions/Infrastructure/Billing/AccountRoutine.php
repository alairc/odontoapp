<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Billing;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Throwable;

/**
 * A routine that goes account by account.
 *
 * It runs on the odonto_backoffice role, whose views already tell which
 * accounts there are, and each account is written inside its tenant under RLS.
 * So it needs neither odonto_system nor new grants for the application (T-364).
 * An account that fails does not stop the others.
 */
final readonly class AccountRoutine
{
    /** The connection of odonto_backoffice (config/database.php). */
    private const string CONNECTION = 'pgsql_backoffice';

    public function __construct(private DatabaseManager $db) {}

    /**
     * @param  callable(Connection): iterable<string>  $accounts  the clinic_ids to go through
     * @param  callable(Uuid): void  $work
     * @return int how many accounts failed
     */
    public function run(callable $accounts, callable $work): int
    {
        return $this->db->usingConnection(self::CONNECTION, fn (): int => $this->each($accounts($this->db->connection()), $work));
    }

    /**
     * For work on the data of the clinics themselves, which odonto_backoffice may
     * not touch (ADR-0016 §7): it only tells which accounts there are, and the
     * work runs on the role of the application.
     *
     * @param  callable(Connection): iterable<string>  $accounts  the clinic_ids to go through
     * @param  callable(Uuid): void  $work
     * @return int how many accounts failed
     */
    public function runAsApplication(callable $accounts, callable $work): int
    {
        return $this->each($this->db->usingConnection(self::CONNECTION, fn (): iterable => $accounts($this->db->connection())), $work);
    }

    /**
     * @param  iterable<string>  $clinicIds
     * @param  callable(Uuid): void  $work
     */
    private function each(iterable $clinicIds, callable $work): int
    {
        $failed = 0;

        foreach ($clinicIds as $clinicId) {
            try {
                $work(new Uuid($clinicId));
            } catch (Throwable $error) {
                report($error);
                $failed++;
            }
        }

        return $failed;
    }
}
