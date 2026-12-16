<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetLocator;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** identity.find_password_reset: SECURITY DEFINER, only the ID and the clinic of a link. */
final readonly class PostgresPasswordResetLocator implements PasswordResetLocator
{
    public function __construct(private DatabaseManager $db) {}

    public function locate(string $tokenHash): ?array
    {
        $row = $this->db->connection()->selectOne('select reset_id, clinic_id from identity.find_password_reset(?)', [$tokenHash]);

        return $row === null ? null : ['reset_id' => new Uuid($row->reset_id), 'clinic_id' => new Uuid($row->clinic_id)];
    }
}
