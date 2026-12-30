<?php

declare(strict_types=1);

namespace OdontoApp\Subscriptions\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use OdontoApp\Subscriptions\Domain\Account\Suspension;
use OdontoApp\Subscriptions\Domain\Account\SuspensionRepository;
use stdClass;

/** subscriptions.account_suspensions under RLS, on the backoffice role. */
final readonly class PostgresSuspensionRepository implements SuspensionRepository
{
    public const string TABLE = 'subscriptions.account_suspensions';

    public function __construct(private DatabaseManager $db) {}

    public function inForce(): ?Suspension
    {
        $row = $this->db->connection()->table(self::TABLE)->whereNull('lifted_at')->lockForUpdate()->first();

        return $row instanceof stdClass
            ? new Suspension(new Uuid($row->suspension_id), new Uuid($row->clinic_id), Timestamp::parse($row->suspended_at), $row->reason)
            : null;
    }

    public function coversDay(DateTimeImmutable $day): bool
    {
        $date = $day->format('Y-m-d');

        return $this->db->connection()->table(self::TABLE)
            ->where('suspended_on', '<=', $date)
            ->where(static fn (Builder $query) => $query->whereNull('lifted_on')->orWhere('lifted_on', '>', $date))
            ->exists();
    }

    public function add(Suspension $suspension): void
    {
        try {
            $this->db->connection()->table(self::TABLE)->insert([
                'suspension_id' => $suspension->id->value,
                'clinic_id' => $suspension->clinicId->value,
                'suspended_on' => $suspension->suspendedOn()->format('Y-m-d'),
                'suspended_at' => Timestamp::of($suspension->suspendedAt),
                'reason' => $suspension->reason,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw Suspension::alreadySuspended();
        }
    }

    public function saveLift(Suspension $suspension): void
    {
        $this->db->connection()->table(self::TABLE)->where('suspension_id', $suspension->id->value)->update([
            'lifted_on' => $suspension->liftedOn()?->format('Y-m-d'),
            'lifted_at' => Timestamp::ofNullable($suspension->liftedAt()),
            'lift_reason' => $suspension->liftReason(),
        ]);
    }
}
