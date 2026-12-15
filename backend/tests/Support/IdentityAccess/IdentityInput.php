<?php

declare(strict_types=1);

namespace Tests\Support\IdentityAccess;

use OdontoApp\IdentityAccess\Application\AcceptInvitation\AcceptInvitation;
use OdontoApp\IdentityAccess\Application\AcceptInvitation\AcceptInvitationCommand;
use OdontoApp\IdentityAccess\Application\InviteTitular\InviteTitular;
use OdontoApp\IdentityAccess\Application\InviteTitular\InviteTitularCommand;
use OdontoApp\IdentityAccess\Application\InviteUser\InviteUser;
use OdontoApp\IdentityAccess\Application\InviteUser\InviteUserCommand;
use OdontoApp\IdentityAccess\Application\Port\InvitationMailer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\Tenancy\InTenant;

/**
 * Fictitious people and accounts for the IdentityAccess tests: the titular is
 * Dra. Maria Teles. The invitations are kept by a RecordingInvitationMailer, so
 * the tests follow the link without a mailbox.
 */
final class IdentityInput
{
    public const string PASSWORD = 'Sorriso#Teles2026';

    public const string TITULAR_EMAIL = 'maria.teles@sorriso.example';

    public const string NEW_PASSWORD = 'Novo#Sorriso2027';

    /** The client IP of the login tests (TEST-NET-3, RFC 5737). */
    public const string LOGIN_IP = '203.0.113.10';

    public static function mailer(): RecordingInvitationMailer
    {
        $mailer = app(InvitationMailer::class);

        if (! $mailer instanceof RecordingInvitationMailer) {
            $mailer = new RecordingInvitationMailer;
            app()->instance(InvitationMailer::class, $mailer);
        }

        return $mailer;
    }

    /**
     * @param  array<string, mixed>  $overrides  named arguments of InviteTitularCommand
     */
    public static function titular(Uuid $clinicId, array $overrides = []): InviteTitularCommand
    {
        return new InviteTitularCommand(...[
            'clinicId' => $clinicId,
            'email' => self::TITULAR_EMAIL,
            'name' => 'Maria Teles',
            'kind' => 'professional',
            'agendaColor' => 'blue',
            'croNumber' => '12345',
            'croState' => 'SP',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides  named arguments of InviteUserCommand
     */
    public static function collaborator(Actor $invitedBy, array $overrides = []): InviteUserCommand
    {
        return new InviteUserCommand(...[
            'actor' => $invitedBy,
            'email' => 'joana.recepcao@sorriso.example',
            'name' => 'Joana Lima',
            'kind' => 'collaborator',
            ...$overrides,
        ]);
    }

    /** Invites the titular; returns the token of the mailed link. */
    public static function inviteTitular(Uuid $clinicId, array $overrides = []): string
    {
        $mailer = self::mailer();
        AsOperator::run(static fn () => app(InviteTitular::class)->handle(self::titular($clinicId, $overrides)));

        return $mailer->last()->token;
    }

    /** Invites a collaborator from inside the clinic; returns the token of the mailed link. */
    public static function inviteCollaborator(Uuid $clinicId, Uuid $invitedBy, array $overrides = []): string
    {
        $mailer = self::mailer();
        $actor = self::actor($clinicId, $invitedBy);
        InTenant::run($clinicId, fn () => app(InviteUser::class)->handle(self::collaborator($actor, $overrides)));

        return $mailer->last()->token;
    }

    /** A collaborator of the account, invited by the titular, who accepted. */
    /** An invitation of a collaborator, not yet accepted; returns its ID. */
    public static function pendingInvitationOf(Uuid $clinicId, Uuid $invitedBy, string $email = 'convite.pendente@sorriso.example'): Uuid
    {
        self::inviteCollaborator($clinicId, $invitedBy, ['email' => $email]);

        return self::mailer()->last()->invitationId;
    }

    public static function collaboratorOf(Uuid $clinicId, Uuid $titular, string $email = 'joana.recepcao@sorriso.example'): Uuid
    {
        return self::accept(self::inviteCollaborator($clinicId, $titular, ['email' => $email]));
    }

    /** A Professional of the account (not the titular), invited by the titular, who accepted. */
    public static function professionalOf(Uuid $clinicId, Uuid $titular, string $email = 'rui.dentista@sorriso.example'): Uuid
    {
        return self::accept(self::inviteCollaborator($clinicId, $titular, [
            'email' => $email,
            'name' => 'Rui Almeida',
            'kind' => 'professional',
            'agendaColor' => 'green',
            'croNumber' => '54321',
            'croState' => 'RJ',
        ]));
    }

    /** The Actor of a user, as CurrentActor builds it for a request of their clinic. */
    public static function actor(Uuid $clinicId, Uuid $userId): Actor
    {
        $user = InTenant::run($clinicId, fn () => app(UserRepository::class)->get($userId));

        return new Actor($user->id(), $user->clinicId(), $user->profile()->kind === UserKind::Professional, $user->isTitular());
    }

    public static function accept(string $token, string $password = self::PASSWORD): Uuid
    {
        return app(AcceptInvitation::class)->handle(new AcceptInvitationCommand($token, $password, $password));
    }

    /**
     * A registered account with its titular, who accepted the invitation.
     *
     * @return array{clinic: Uuid, user: Uuid}
     */
    public static function account(?string $document = null, string $email = self::TITULAR_EMAIL): array
    {
        $clinic = ClinicInput::register(ClinicInput::company(['document' => $document ?? ClinicInput::CNPJ]));
        $user = self::accept(self::inviteTitular($clinic, ['email' => $email]));

        return ['clinic' => $clinic, 'user' => $user];
    }

    /**
     * An identity.users row as a raw insert would write it, for the constraint tests.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function userRow(Uuid $clinicId, array $overrides = []): array
    {
        return [
            'user_id' => Uuid::generate(app(Clock::class))->value,
            'clinic_id' => $clinicId->value,
            'name' => 'Joana Lima',
            'email' => 'joana@sorriso.example',
            'kind' => 'collaborator',
            'is_titular' => false,
            'agenda_color' => null,
            'cro_number' => null,
            'cro_state' => null,
            'password_hash' => '$argon2id$x',
            'version' => 1,
            'joined_at' => '2026-12-12 12:00:00+00',
            'password_changed_at' => '2026-12-12 12:00:00+00',
            'updated_at' => '2026-12-12 12:00:00+00',
            ...$overrides,
        ];
    }
}
