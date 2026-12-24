<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Application\Port\StoredCredentials;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The login lookups, through the SECURITY DEFINER functions of the identity
 * schema (ADR-0004 §5, T-069): they work without a tenant and return only these
 * three columns.
 */
final readonly class PostgresCredentialDirectory implements CredentialDirectory
{
    public function __construct(private DatabaseManager $db) {}

    public function findByEmail(Email $email): ?StoredCredentials
    {
        return self::credentials($this->db->connection()->selectOne(
            'select user_id, clinic_id, password_hash from identity.find_login(?)',
            [$email->value],
        ));
    }

    public function findByUserId(Uuid $userId): ?StoredCredentials
    {
        return self::credentials($this->db->connection()->selectOne(
            'select user_id, clinic_id, password_hash from identity.find_session_user(?::uuid)',
            [$userId->value],
        ));
    }

    public function emailInUse(Email $email): bool
    {
        return (bool) $this->db->connection()->scalar('select identity.email_in_use(?)', [$email->value]);
    }

    /**
     * @param  object{user_id: string, clinic_id: string, password_hash: string}|null  $row
     */
    private static function credentials(?object $row): ?StoredCredentials
    {
        if ($row === null) {
            return null;
        }

        return new StoredCredentials(new Uuid($row->user_id), new Uuid($row->clinic_id), new PasswordHash($row->password_hash));
    }
}
