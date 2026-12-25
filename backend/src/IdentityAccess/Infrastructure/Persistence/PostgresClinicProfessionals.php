<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\IdentityAccess\Contracts\Members\ProfessionalLicense;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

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

    public function names(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        /** @var array<string, string> $names */
        $names = $this->db->connection()->table('identity.users')
            ->whereIn('user_id', array_map(static fn (Uuid $id): string => $id->value, $userIds))
            ->pluck('name', 'user_id')
            ->all();

        return $names;
    }

    public function licenseOf(Uuid $userId): ?ProfessionalLicense
    {
        $row = $this->db->connection()->table('identity.users')
            ->where('user_id', $userId->value)
            ->where('kind', 'professional')
            ->whereNull('deactivated_at')
            ->whereNotNull('cro_number')
            ->first(['name', 'cro_number', 'cro_state']);

        return $row instanceof stdClass
            ? new ProfessionalLicense((string) $row->name, (string) $row->cro_number, (string) $row->cro_state)
            : null;
    }
}
