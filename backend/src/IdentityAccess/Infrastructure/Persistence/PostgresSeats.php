<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\IdentityAccess\Application\Port\SeatCounter;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicSeats;
use OdontoApp\IdentityAccess\Contracts\Members\SeatsInUse;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * identity.users and identity.invitations of the current tenant. A removed
 * user and an invitation accepted, canceled or expired take no seat (D-094).
 */
final readonly class PostgresSeats implements ClinicSeats, SeatCounter
{
    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
        private Clock $clock,
    ) {}

    public function inUse(): SeatsInUse
    {
        $users = $this->ofTenant(PostgresUserRepository::TABLE)->whereNull('deactivated_at');
        $invitations = $this->ofTenant(PostgresInvitationRepository::TABLE)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', Timestamp::of($this->clock->now()));

        return new SeatsInUse(
            self::professionals($users) + self::professionals($invitations),
            $users->count() + $invitations->count(),
        );
    }

    public function countForUpdate(): SeatsInUse
    {
        $this->db->connection()->select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['identity.seats:'.$this->tenant->clinicId()->value]);

        return $this->inUse();
    }

    private function ofTenant(string $table): Builder
    {
        return $this->db->connection()->table($table)->where('clinic_id', $this->tenant->clinicId()->value);
    }

    private static function professionals(Builder $people): int
    {
        return $people->clone()->where('kind', 'professional')->count();
    }
}
