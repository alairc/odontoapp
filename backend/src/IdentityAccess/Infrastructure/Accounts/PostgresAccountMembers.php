<?php

declare(strict_types=1);

namespace OdontoApp\IdentityAccess\Infrastructure\Accounts;

use Illuminate\Database\DatabaseManager;
use OdontoApp\Clinics\Contracts\ClinicDirectory;
use OdontoApp\IdentityAccess\Application\ChangeTitular\ChangeTitular;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationIssuer;
use OdontoApp\IdentityAccess\Application\InviteTitular\InviteTitular;
use OdontoApp\IdentityAccess\Application\InviteTitular\InviteTitularCommand;
use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Application\Port\TitularRoster;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountMembers;
use OdontoApp\IdentityAccess\Contracts\Accounts\AccountTitular;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularData;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularWelcome;
use OdontoApp\Shared\Application\Authorization\OperatorGate;
use OdontoApp\Shared\Application\Tenancy\Tenant;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;

/**
 * AccountMembers for the backoffice: writes through the use cases; the reads
 * across accounts through identity.backoffice_account_members, on the
 * connection of the request (only odonto_backoffice may read the view, T-100).
 */
final readonly class PostgresAccountMembers implements AccountMembers
{
    public const string VIEW = 'identity.backoffice_account_members';

    public function __construct(
        private DatabaseManager $db,
        private InviteTitular $inviteTitular,
        private ChangeTitular $changeTitular,
        private CredentialDirectory $credentials,
        private TitularRoster $roster,
        private ClinicDirectory $clinics,
        private TenantContext $tenant,
        private OperatorGate $operators,
        private Clock $clock,
    ) {}

    public function checkTitular(TitularData $titular): void
    {
        [$email] = InvitationIssuer::invitee($titular->email, $titular->name, $titular->kind, $titular->agendaColor, $titular->croNumber, $titular->croState);

        if ($this->credentials->emailInUse($email)) {
            throw InvitationIssuer::emailInUse();
        }
    }

    public function inviteTitular(Uuid $clinicId, TitularData $titular, ?TitularWelcome $welcome = null): bool
    {
        return $this->inviteTitular->handle(new InviteTitularCommand(
            $clinicId,
            $titular->email,
            $titular->name,
            $titular->kind,
            $titular->agendaColor,
            $titular->croNumber,
            $titular->croState,
            $welcome,
        ))->emailed;
    }

    public function changeTitular(Uuid $clinicId, Uuid $newTitular, string $reason): void
    {
        $this->changeTitular->handle($clinicId, $newTitular, $reason);
    }

    public function titulars(array $clinicIds): array
    {
        $titulars = [];
        foreach ($clinicIds as $clinicId) {
            $titulars[$clinicId->value] = new AccountTitular($clinicId, 0, AccountTitular::NONE);
        }

        if ($titulars === []) {
            return [];
        }

        $now = $this->clock->now();
        $rows = $this->db->connection()->table(self::VIEW)->whereIn('clinic_id', array_keys($titulars))->get();

        foreach ($rows as $row) {
            $clinicId = new Uuid($row->clinic_id);
            $users = (int) $row->users_count;

            if ($row->titular_email !== null) {
                $titulars[$clinicId->value] = new AccountTitular($clinicId, $users, AccountTitular::ACTIVE, $row->titular_name, $row->titular_email);

                continue;
            }

            if ($row->invitation_email !== null) {
                $expiresAt = Timestamp::parse($row->invitation_expires_at)->setTimezone($now->getTimezone());
                $state = $now < $expiresAt ? AccountTitular::INVITED : AccountTitular::EXPIRED;
                $titulars[$clinicId->value] = new AccountTitular($clinicId, $users, $state, $row->invitation_name, $row->invitation_email, $expiresAt);

                continue;
            }

            $titulars[$clinicId->value] = new AccountTitular($clinicId, $users, AccountTitular::NONE);
        }

        return $titulars;
    }

    public function clinicsByTitularEmail(string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        /** @var list<string> $ids */
        $ids = $this->db->connection()->table(self::VIEW)
            ->where(static fn ($match) => $match->where('titular_email', 'ilike', $like)->orWhere('invitation_email', 'ilike', $like))
            ->orderBy('clinic_id')
            ->pluck('clinic_id')
            ->all();

        return array_map(static fn (string $id): Uuid => new Uuid($id), $ids);
    }

    public function members(Uuid $clinicId): array
    {
        $this->operators->operatorId();

        $clinic = $this->clinics->find($clinicId)
            ?? throw DomainException::notFound('CLINIC_NOT_FOUND', 'Clínica não encontrada.');

        return $this->tenant->run(new Tenant($clinic->clinicId, $clinic->timeZone), fn (): array => $this->roster->members());
    }
}
