<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationIssuer;
use OdontoApp\IdentityAccess\Application\InviteTitular\InviteTitular;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * identity.users on the application connection. Every query also filters by the
 * tenant's clinic_id (ADR-0004 §2), on top of RLS: without a tenant it fails
 * closed before reaching the database.
 */
final readonly class PostgresUserRepository implements UserRepository
{
    public const string TABLE = 'identity.users';

    public function __construct(
        private DatabaseManager $db,
        private TenantContext $tenant,
    ) {}

    public function add(User $user): void
    {
        $profile = $user->profile();
        $joinedAt = Timestamp::of($user->joinedAt());

        try {
            $this->db->connection()->table(self::TABLE)->insert([
                'user_id' => $user->id()->value,
                'clinic_id' => $user->clinicId()->value,
                'email' => $user->email()->value,
                'name' => $profile->name->value,
                'kind' => $profile->kind->value,
                'is_titular' => $user->isTitular(),
                'agenda_color' => $profile->agendaColor?->value,
                'cro_number' => $profile->cro?->number,
                'cro_state' => $profile->cro?->state->value,
                'password_hash' => $user->passwordHash()->value,
                'version' => 1,
                'joined_at' => $joinedAt,
                'password_changed_at' => Timestamp::of($user->passwordChangedAt()),
                'updated_at' => $joinedAt,
            ]);
        } catch (UniqueConstraintViolationException $error) {
            throw match (true) {
                str_contains($error->getMessage(), 'users_email_unique') => InvitationIssuer::emailInUse(),
                str_contains($error->getMessage(), 'users_one_titular_per_clinic') => InviteTitular::titularExists(),
                default => $error,
            };
        }

        $user->markPersisted();
    }

    public function save(User $user): void
    {
        $updated = $this->query()
            ->where('user_id', $user->id()->value)
            ->where('version', $user->version())
            ->update([
                'name' => $user->profile()->name->value,
                'kind' => $user->profile()->kind->value,
                'agenda_color' => $user->profile()->agendaColor?->value,
                'cro_number' => $user->profile()->cro?->number,
                'cro_state' => $user->profile()->cro?->state->value,
                'password_hash' => $user->passwordHash()->value,
                'password_changed_at' => Timestamp::of($user->passwordChangedAt()),
                'deactivated_at' => $user->deactivatedAt() === null ? null : Timestamp::of($user->deactivatedAt()),
                'version' => $user->version() + 1,
                'updated_at' => Timestamp::of($user->updatedAt()),
            ]);

        if ($updated !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }

        $user->markPersisted();
    }

    public function get(Uuid $id): User
    {
        $row = $this->query()->where('user_id', $id->value)->first();

        if ($row === null) {
            throw DomainException::notFound('USER_NOT_FOUND', 'Usuário não encontrado.');
        }

        return User::restore(
            new Uuid($row->user_id),
            new Uuid($row->clinic_id),
            new Email($row->email),
            MemberProfile::fromInput($row->name, $row->kind, $row->agenda_color, $row->cro_number, $row->cro_state),
            (bool) $row->is_titular,
            new PasswordHash($row->password_hash),
            Timestamp::parse($row->joined_at),
            Timestamp::parse($row->password_changed_at),
            Timestamp::parse($row->updated_at),
            (int) $row->version,
            $row->deactivated_at === null ? null : Timestamp::parse($row->deactivated_at),
        );
    }

    public function hasTitular(): bool
    {
        // One column, not "*": the backoffice reads users without password_hash (T-101).
        return $this->query()->select('user_id')->where('is_titular', true)->exists();
    }

    private function query(): Builder
    {
        return $this->db->connection()->table(self::TABLE)->where('clinic_id', $this->tenant->clinicId()->value);
    }
}
