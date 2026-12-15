<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use OdontoApp\IdentityAccess\Application\ListUsers\MemberView;
use OdontoApp\IdentityAccess\Application\ListUsers\PendingInvitationView;
use OdontoApp\IdentityAccess\Application\Port\MemberDirectory;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** identity.users and identity.invitations of the current tenant, never the secrets. */
final readonly class PostgresMemberDirectory implements MemberDirectory
{
    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function members(): array
    {
        $rows = $this->db->connection()->table(PostgresUserRepository::TABLE)
            ->select(['user_id', 'name', 'email', 'kind', 'is_titular', 'agenda_color', 'cro_number', 'cro_state', 'joined_at', 'deactivated_at'])
            ->where('clinic_id', $this->tenant->clinicId()->value)
            ->orderByDesc('is_titular')
            ->orderBy('name')
            ->orderBy('user_id')
            ->get();

        return array_values(array_map(static fn (stdClass $row): MemberView => new MemberView(
            new Uuid($row->user_id),
            $row->name,
            $row->email,
            $row->kind,
            (bool) $row->is_titular,
            $row->agenda_color,
            $row->cro_number,
            $row->cro_state,
            Timestamp::parse($row->joined_at),
            $row->deactivated_at === null ? null : Timestamp::parse($row->deactivated_at),
        ), $rows->all()));
    }

    public function pendingInvitations(): array
    {
        $rows = $this->db->connection()->table(PostgresInvitationRepository::TABLE)
            ->select(['invitation_id', 'name', 'email', 'kind', 'issued_at', 'expires_at'])
            ->where('clinic_id', $this->tenant->clinicId()->value)
            ->where('is_titular', false)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->orderByDesc('issued_at')
            ->orderBy('invitation_id')
            ->get();

        return array_values(array_map(static fn (stdClass $row): PendingInvitationView => new PendingInvitationView(
            new Uuid($row->invitation_id),
            $row->name,
            $row->email,
            $row->kind,
            Timestamp::parse($row->issued_at),
            Timestamp::parse($row->expires_at),
        ), $rows->all()));
    }
}
