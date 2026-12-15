<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\IdentityAccess\Application\Port\TitularRoster;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMember;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * identity.users of the current tenant, only the columns the backoffice may
 * read (T-101): never "select *".
 */
final readonly class PostgresTitularRoster implements TitularRoster
{
    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function members(): array
    {
        $rows = $this->query()
            ->select(['user_id', 'name', 'email', 'kind', 'is_titular'])
            // A removed user is not a member and never becomes the titular (RN-IAM-036).
            ->whereNull('deactivated_at')
            ->orderByDesc('is_titular')
            ->orderBy('name')
            ->orderBy('user_id')
            ->get();

        return array_values(array_map(
            static fn (object $row): AccountMember => new AccountMember(new Uuid($row->user_id), $row->name, $row->email, $row->kind, (bool) $row->is_titular),
            $rows->all(),
        ));
    }

    public function transfer(Uuid $from, Uuid $to, DateTimeImmutable $now): void
    {
        // The old titular first: the unique index allows one titular per account at any moment.
        foreach ([[$from, true, false], [$to, false, true]] as [$userId, $was, $becomes]) {
            $updated = $this->query()
                ->where('user_id', $userId->value)
                ->where('is_titular', $was)
                ->whereNull('deactivated_at')
                ->increment('version', 1, [
                    'is_titular' => $becomes,
                    'updated_at' => Timestamp::of($now),
                ]);

            if ($updated !== 1) {
                throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
            }
        }
    }

    private function query(): Builder
    {
        return $this->db->connection()->table(PostgresUserRepository::TABLE)->where('clinic_id', $this->tenant->clinicId()->value);
    }
}
