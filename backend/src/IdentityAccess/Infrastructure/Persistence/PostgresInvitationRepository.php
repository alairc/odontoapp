<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\IdentityAccess\Domain\Invitation;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\InvitationToken;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/** identity.invitations of the current tenant (ADR-0004 §2 and RLS). */
final readonly class PostgresInvitationRepository implements InvitationRepository
{
    public const string TABLE = 'identity.invitations';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function add(Invitation $invitation): void
    {
        $profile = $invitation->profile();

        $this->db->connection()->table(self::TABLE)->insert([
            'invitation_id' => $invitation->id()->value,
            'clinic_id' => $invitation->clinicId()->value,
            'token_hash' => $invitation->tokenHash(),
            'email' => $invitation->email()->value,
            'name' => $profile->name->value,
            'kind' => $profile->kind->value,
            'is_titular' => $invitation->isForTitular(),
            'agenda_color' => $profile->agendaColor?->value,
            'cro_number' => $profile->cro?->number,
            'cro_state' => $profile->cro?->state->value,
            'invited_by' => $invitation->invitedBy()?->value,
            'issued_at' => Timestamp::of($invitation->issuedAt()),
            'expires_at' => Timestamp::of($invitation->expiresAt()),
            'version' => 1,
            'updated_at' => Timestamp::of($invitation->issuedAt()),
        ]);

        $invitation->markPersisted();
    }

    public function save(Invitation $invitation): void
    {
        $acceptedAt = $invitation->acceptedAt();
        $revokedAt = $invitation->revokedAt();

        $updated = $this->query()
            ->where('invitation_id', $invitation->id()->value)
            ->where('version', $invitation->version())
            ->update([
                'accepted_at' => $acceptedAt === null ? null : Timestamp::of($acceptedAt),
                'accepted_by' => $invitation->acceptedBy()?->value,
                'revoked_at' => $revokedAt === null ? null : Timestamp::of($revokedAt),
                'version' => $invitation->version() + 1,
                'updated_at' => Timestamp::of($acceptedAt ?? $revokedAt ?? $invitation->issuedAt()),
            ]);

        if ($updated !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $invitation->markPersisted();
    }

    public function get(Uuid $id): Invitation
    {
        $row = $this->query()->where('invitation_id', $id->value)->first();

        if ($row === null) {
            throw InvitationToken::notFound();
        }

        return self::invitation($row);
    }

    public function pendingForTitular(): array
    {
        $rows = $this->query()->where('is_titular', true)->whereNull('accepted_at')->whereNull('revoked_at')->orderBy('issued_at')->get();

        return array_values(array_map(self::invitation(...), $rows->all()));
    }

    private static function invitation(stdClass $row): Invitation
    {
        return Invitation::restore(
            new Uuid($row->invitation_id),
            new Uuid($row->clinic_id),
            $row->token_hash,
            new Email($row->email),
            MemberProfile::fromInput($row->name, $row->kind, $row->agenda_color, $row->cro_number, $row->cro_state),
            (bool) $row->is_titular,
            $row->invited_by === null ? null : new Uuid($row->invited_by),
            Timestamp::parse($row->issued_at),
            Timestamp::parse($row->expires_at),
            $row->accepted_at === null ? null : Timestamp::parse($row->accepted_at),
            $row->accepted_by === null ? null : new Uuid($row->accepted_by),
            $row->revoked_at === null ? null : Timestamp::parse($row->revoked_at),
            (int) $row->version,
        );
    }

    private function query(): Builder
    {
        return $this->db->connection()->table(self::TABLE)->where('clinic_id', $this->tenant->clinicId()->value);
    }
}
