<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** identity.users under RLS: a user of another clinic is never found (ADR-0004). */
final readonly class PostgresClinicProfessionals implements ClinicProfessionals
{
    public function __construct(private DatabaseManager $db) {}

    public function isActiveProfessional(Uuid $userId): bool
    {
        return $this->db->connection()->table('identity.users')
            ->where('user_id', $userId->value)
            ->where('kind', 'professional')
            ->whereNull('deactivated_at')
            ->exists();
    }
}
