<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\IdentityAccess\Domain\PasswordReset;
use OdontoApp\IdentityAccess\Domain\PasswordResetRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordResetToken;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** identity.password_resets of the current tenant, also filtered by clinic_id (ADR-0004 §2). */
final readonly class PostgresPasswordResetRepository implements PasswordResetRepository
{
    public const string TABLE = 'identity.password_resets';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function add(PasswordReset $reset): void
    {
        $this->db->connection()->table(self::TABLE)->insert([
            'reset_id' => $reset->id()->value,
            'clinic_id' => $reset->clinicId()->value,
            'user_id' => $reset->userId()->value,
            'token_hash' => $reset->tokenHash(),
            'issued_at' => Timestamp::of($reset->issuedAt()),
            'expires_at' => Timestamp::of($reset->expiresAt()),
            'version' => 1,
        ]);

        $reset->markPersisted();
    }

    public function save(PasswordReset $reset): void
    {
        $usedAt = $reset->usedAt();
        $revokedAt = $reset->revokedAt();

        $updated = $this->query()
            ->where('reset_id', $reset->id()->value)
            ->where('version', $reset->version())
            ->update([
                'used_at' => $usedAt === null ? null : Timestamp::of($usedAt),
                'revoked_at' => $revokedAt === null ? null : Timestamp::of($revokedAt),
                'version' => $reset->version() + 1,
            ]);

        if ($updated !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $reset->markPersisted();
    }

    public function get(Uuid $id): PasswordReset
    {
        $row = $this->query()->where('reset_id', $id->value)->first();

        return $row === null ? throw PasswordResetToken::notFound() : self::reset($row);
    }

    public function openFor(Uuid $userId): array
    {
        $rows = $this->query()
            ->where('user_id', $userId->value)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->orderBy('issued_at')
            ->get();

        return array_values(array_map(self::reset(...), $rows->all()));
    }

    private static function reset(stdClass $row): PasswordReset
    {
        return PasswordReset::restore(
            new Uuid($row->reset_id),
            new Uuid($row->clinic_id),
            new Uuid($row->user_id),
            $row->token_hash,
            Timestamp::parse($row->issued_at),
            Timestamp::parse($row->expires_at),
            $row->used_at === null ? null : Timestamp::parse($row->used_at),
            $row->revoked_at === null ? null : Timestamp::parse($row->revoked_at),
            (int) $row->version,
        );
    }

    private function query(): Builder
    {
        return $this->db->connection()->table(self::TABLE)->where('clinic_id', $this->tenant->clinicId()->value);
    }
}
