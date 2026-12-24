<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/** identity.user_permissions, filtered by the tenant and, under it, by RLS. */
final readonly class PostgresPermissionStore implements PermissionStore
{
    public const string TABLE = 'identity.user_permissions';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function grantedTo(Uuid $userId): array
    {
        /** @var list<string> */
        return $this->query()->where('user_id', $userId->value)->orderBy('permission_key')->pluck('permission_key')->all();
    }

    public function grant(Uuid $userId, array $keys, ?Uuid $grantedBy, DateTimeImmutable $at): void
    {
        $clinicId = $this->tenant->clinicId()->value;

        $this->db->connection()->table(self::TABLE)->insert(array_map(static fn (string $key): array => [
            'clinic_id' => $clinicId,
            'user_id' => $userId->value,
            'permission_key' => $key,
            'granted_by' => $grantedBy?->value,
            'granted_at' => Timestamp::of($at),
        ], $keys));
    }

    public function revoke(Uuid $userId, array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $this->query()->where('user_id', $userId->value)->whereIn('permission_key', $keys)->delete();
    }

    private function query(): Builder
    {
        return $this->db->connection()->table(self::TABLE)->where('clinic_id', $this->tenant->clinicId()->value);
    }
}
