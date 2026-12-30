<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Accounts;

use DateTimeZone;
use Illuminate\Database\DatabaseManager;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Application\SuspendAccount\ReactivateAccount;
use OdontoApp\Subscriptions\Application\SuspendAccount\SuspendAccount;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituations;
use OdontoApp\Subscriptions\Domain\Account\AccountStanding;
use OdontoApp\Subscriptions\Domain\Invoice\InvoiceStatus;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use stdClass;

/** AccountSituations for the backoffice: writes through the use cases, reads through the views across accounts (T-100). */
final readonly class PostgresAccountSituations implements AccountSituations
{
    public const string SUSPENSIONS_VIEW = 'subscriptions.backoffice_suspensions';

    public function __construct(
        private DatabaseManager $db,
        private ClinicDirectory $directory,
        private Clock $clock,
        private SuspendAccount $suspendAccount,
        private ReactivateAccount $reactivateAccount,
    ) {}

    public function of(array $clinicIds): array
    {
        return $this->read($clinicIds, new DateTimeZone(Clock::DEFAULT_TIME_ZONE));
    }

    public function find(Uuid $clinicId): AccountSituationRecord
    {
        return $this->read([$clinicId], $this->directory->find($clinicId)->timeZone ?? new DateTimeZone(Clock::DEFAULT_TIME_ZONE))[$clinicId->value];
    }

    public function suspend(Uuid $clinicId, string $reason): void
    {
        $this->suspendAccount->handle($clinicId, $reason);
    }

    public function reactivate(Uuid $clinicId, string $reason): void
    {
        $this->reactivateAccount->handle($clinicId, $reason);
    }

    /**
     * @param  list<Uuid>  $clinicIds
     * @return array<string, AccountSituationRecord>
     */
    private function read(array $clinicIds, DateTimeZone $timeZone): array
    {
        $ids = array_map(static fn (Uuid $id): string => $id->value, $clinicIds);
        $today = TrialPeriod::day($this->clock->inTimeZone($timeZone)->now());
        $db = $this->db->connection();
        $trials = $db->table(PostgresAccountSubscriptions::VIEW)->whereIn('clinic_id', $ids)->pluck('trial_ends_on', 'clinic_id');
        $dues = $db->table(PostgresAccountInvoices::VIEW)->whereIn('clinic_id', $ids)->where('status', InvoiceStatus::Open->value)
            ->groupBy('clinic_id')->selectRaw('clinic_id, min(due_on) AS oldest_due_on')->pluck('oldest_due_on', 'clinic_id');
        $suspensions = $db->table(self::SUSPENSIONS_VIEW)->whereIn('clinic_id', $ids)->get()->keyBy('clinic_id');
        $records = [];

        foreach ($ids as $id) {
            /** @var stdClass|null $suspension */
            $suspension = $suspensions->get($id);
            $suspendedAt = Timestamp::parseNullable($suspension?->suspended_at);
            $standing = new AccountStanding($today, Timestamp::parseNullable($trials->get($id)), Timestamp::parseNullable($dues->get($id)), $suspension !== null, $suspendedAt);
            $records[$id] = new AccountSituationRecord(
                $standing->state()->value,
                $standing->isInGrace() ? $standing->regularizeBy() : null,
                $standing->delinquentSince(),
                $standing->daysDelinquent(),
                $suspendedAt,
                $suspension?->reason,
            );
        }

        return $records;
    }
}
