<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\IdentityAccess\Application\Port\InvitationLocation;
use OdontoApp\IdentityAccess\Application\Port\InvitationLocator;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** identity.find_invitation(): token hash → invitation and clinic IDs, nothing else (ADR-0004 §5). */
final readonly class PostgresInvitationLocator implements InvitationLocator
{
    public function __construct(private DatabaseManager $db) {}

    public function locate(string $tokenHash): ?InvitationLocation
    {
        $row = $this->db->connection()->selectOne(
            'select invitation_id, clinic_id from identity.find_invitation(?)',
            [$tokenHash],
        );

        return $row === null ? null : new InvitationLocation(new Uuid($row->invitation_id), new Uuid($row->clinic_id));
    }
}
