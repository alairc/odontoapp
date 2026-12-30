<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\IdentityAccess\Application\AcceptInvitation\AcceptInvitation;
use OdontoApp\IdentityAccess\Application\AcceptInvitation\AcceptInvitationCommand;
use OdontoApp\IdentityAccess\Application\InspectInvitation\InspectInvitation;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationIssuer;
use OdontoApp\IdentityAccess\Application\Invitation\InvitationLinks;
use OdontoApp\IdentityAccess\Application\InviteTitular\InviteTitular;
use OdontoApp\IdentityAccess\Application\InviteUser\InviteUser;
use OdontoApp\IdentityAccess\Application\Port\PasswordHasher;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordHash;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresInvitationLocator;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresInvitationRepository;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresUserRepository;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Tenancy\TenantNotResolved;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Tenancy\InTenant;

mutates(
    InviteTitular::class,
    InviteUser::class,
    InvitationIssuer::class,
    InvitationLinks::class,
    InspectInvitation::class,
    AcceptInvitation::class,
    PostgresUserRepository::class,
    PostgresInvitationRepository::class,
    PostgresInvitationLocator::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-12 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    $this->mailer = IdentityInput::mailer();
    $this->clinic = ClinicInput::register();
});

test('RN-IAM-010: the titular is invited by e-mail with a single-use link valid for 72 hours, stored only as a hash', function (): void {
    $invitationId = AsOperator::run(fn () => app(InviteTitular::class)->handle(IdentityInput::titular($this->clinic)))->invitationId;
    $letter = $this->mailer->last();

    $row = InTenant::run($this->clinic, fn () => DB::table('identity.invitations')->where('invitation_id', $invitationId->value)->first());

    expect($letter->invitationId->equals($invitationId))->toBeTrue()
        ->and($letter->email)->toBe('maria.teles@sorriso.example')
        ->and($letter->name)->toBe('Maria Teles')
        ->and($letter->clinicName)->toBe('Clínica Sorriso')
        ->and($letter->titular)->toBeTrue()
        ->and($letter->expiresAt->format('Y-m-d H:i'))->toBe('2026-12-15 09:00')
        ->and($row->token_hash)->toBe(hash('sha256', $letter->token))
        ->and($row->token_hash)->not->toContain($letter->token)
        ->and($row->clinic_id)->toBe($this->clinic->value)
        ->and($row->is_titular)->toBeTrue()
        ->and($row->kind)->toBe('professional')
        ->and($row->agenda_color)->toBe('blue')
        ->and($row->cro_number)->toBe('12345')
        ->and($row->cro_state)->toBe('SP')
        ->and($row->invited_by)->toBe('01936a00-0000-7000-8000-0000000000bb')
        ->and($row->accepted_at)->toBeNull()
        ->and(app(TenantContext::class)->isActive())->toBeFalse();
});

test('RN-IAM-010: issuing an invitation is audited in the clinic, with the operator who invited', function (): void {
    $invitationId = AsOperator::run(fn () => app(InviteTitular::class)->handle(IdentityInput::titular($this->clinic)))->invitationId;

    $audit = InTenant::run($this->clinic, fn () => DB::table('shared.audit_log')->where('action', 'identity.invitation_issued')->first());

    expect($audit->subject_type)->toBe('identity.invitation')
        ->and($audit->subject_id)->toBe($invitationId->value)
        ->and($audit->actor_id)->toBe('01936a00-0000-7000-8000-0000000000bb')
        ->and(json_decode($audit->metadata, true))->toBe(['kind' => 'professional', 'titular' => true]);
});

test('RN-IAM-010: the link shows who is invited, to which clinic, until when', function (): void {
    $token = IdentityInput::inviteTitular($this->clinic);

    $view = app(InspectInvitation::class)->handle($token);

    expect($view->name)->toBe('Maria Teles')
        ->and($view->email)->toBe('maria.teles@sorriso.example')
        ->and($view->kind)->toBe('professional')
        ->and($view->titular)->toBeTrue()
        ->and($view->clinicName)->toBe('Clínica Sorriso')
        ->and($view->expiresAt->format('Y-m-d H:i'))->toBe('2026-12-15 09:00')
        ->and(app(TenantContext::class)->isActive())->toBeFalse();
});

test('RN-IAM-014: accepting the titular invitation creates the titular, with the invited profile and a hashed password', function (): void {
    $userId = IdentityInput::accept(IdentityInput::inviteTitular($this->clinic));

    $user = InTenant::run($this->clinic, fn () => app(UserRepository::class)->get($userId));

    expect($user->isTitular())->toBeTrue()
        ->and($user->clinicId()->equals($this->clinic))->toBeTrue()
        ->and($user->email()->value)->toBe('maria.teles@sorriso.example')
        ->and($user->profile()->kind)->toBe(UserKind::Professional)
        ->and($user->profile()->cro?->number)->toBe('12345')
        ->and($user->passwordHash()->value)->toStartWith('$argon2id$')
        ->and(password_verify(IdentityInput::PASSWORD, $user->passwordHash()->value))->toBeTrue()
        ->and($user->version())->toBe(1)
        ->and($user->joinedAt()->format('Y-m-d H:i'))->toBe('2026-12-12 12:00')
        ->and(app(TenantContext::class)->isActive())->toBeFalse();
});

test('RN-IAM-010: accepting publishes identity.user_joined.v1, marks the link used and audits, in one transaction', function (): void {
    $this->clock->advance('PT1H');
    $userId = IdentityInput::accept(IdentityInput::inviteTitular($this->clinic));

    [$outbox, $invitation, $audit] = InTenant::run($this->clinic, fn (): array => [
        DB::table('shared.outbox_messages')->where('event_name', 'identity.user_joined.v1')->first(),
        DB::table('identity.invitations')->first(),
        DB::table('shared.audit_log')->where('action', 'identity.user_joined')->first(),
    ]);

    expect(json_decode($outbox->payload, true))->toEqual([
        'name' => 'Maria Teles',
        'kind' => 'professional',
        'titular' => true,
        'user_id' => $userId->value,
        'agenda_color' => 'blue',
    ])
        ->and($invitation->accepted_by)->toBe($userId->value)
        ->and($invitation->accepted_at)->not->toBeNull()
        ->and($invitation->version)->toBe(2)
        ->and($audit->subject_id)->toBe($userId->value)
        ->and($audit->actor_id)->toBe($userId->value)
        ->and(json_decode($audit->metadata, true))->toBe(['kind' => 'professional', 'titular' => true, 'invitation_id' => $invitation->invitation_id]);
});

test('RN-IAM-010: a used link is refused, to inspect and to accept again', function (): void {
    $token = IdentityInput::inviteTitular($this->clinic);
    IdentityInput::accept($token);

    expect(Violated::error(fn () => app(InspectInvitation::class)->handle($token))->errorCode)->toBe('INVITATION_ALREADY_USED')
        ->and(Violated::error(fn () => IdentityInput::accept($token))->errorCode)->toBe('INVITATION_ALREADY_USED')
        ->and(InTenant::run($this->clinic, fn (): int => DB::table('identity.users')->count()))->toBe(1);
});

test('RN-IAM-010: an expired link is refused after 72 hours', function (): void {
    $token = IdentityInput::inviteTitular($this->clinic);
    $this->clock->advance('PT72H');

    expect(Violated::error(fn () => app(InspectInvitation::class)->handle($token))->errorCode)->toBe('INVITATION_EXPIRED')
        ->and(Violated::error(fn () => IdentityInput::accept($token))->errorCode)->toBe('INVITATION_EXPIRED')
        ->and(InTenant::run($this->clinic, fn (): int => DB::table('identity.users')->count()))->toBe(0);
});

test('RN-IAM-010: an unknown or malformed token is not found, without saying more', function (string $token): void {
    $error = Violated::error(fn () => app(InspectInvitation::class)->handle($token));

    expect($error->errorCode)->toBe('INVITATION_NOT_FOUND')
        ->and($error->kind)->toBe(ErrorKind::NotFound)
        ->and(Violated::error(fn () => IdentityInput::accept($token))->errorCode)->toBe('INVITATION_NOT_FOUND');
})->with(['unknown' => [str_repeat('A', 43)], 'malformed' => ['abc']]);

test('RN-IAM-012: a weak password is refused with every broken rule, before anything is written', function (): void {
    $token = IdentityInput::inviteTitular($this->clinic);

    expect(Violated::fields(fn () => app(AcceptInvitation::class)->handle(new AcceptInvitationCommand($token, 'senha123', 'senha124'))))->toBe([
        ['PASSWORD_CONFIRMATION_MISMATCH', 'password_confirmation'],
        ['PASSWORD_TOO_COMMON', 'password'],
    ])->and(InTenant::run($this->clinic, fn (): int => DB::table('identity.users')->count()))->toBe(0);

    // The link still works with a good password.
    IdentityInput::accept($token);
});

test('RN-IAM-014: an account has exactly one titular', function (): void {
    IdentityInput::accept(IdentityInput::inviteTitular($this->clinic));

    $error = Violated::error(fn () => AsOperator::run(fn () => app(InviteTitular::class)->handle(IdentityInput::titular($this->clinic, ['email' => 'mais.uma@sorriso.example']))));

    expect($error->errorCode)->toBe('TITULAR_ALREADY_EXISTS')
        ->and($error->kind)->toBe(ErrorKind::Conflict);
});

test('RN-IAM-014: two pending invitations of the titular written side by side: only the first accepted becomes titular', function (): void {
    $first = IdentityInput::inviteTitular($this->clinic);
    $firstId = InTenant::run($this->clinic, fn () => DB::table('identity.invitations')->value('invitation_id'));
    // A second pending invitation as a race would leave it, without the revocation of InviteTitular.
    $second = IdentityInput::inviteTitular($this->clinic, ['email' => 'outra.titular@sorriso.example']);
    InTenant::run($this->clinic, fn () => DB::table('identity.invitations')->where('invitation_id', $firstId)->update(['revoked_at' => null]));

    IdentityInput::accept($first);

    expect(Violated::error(fn () => IdentityInput::accept($second))->errorCode)->toBe('TITULAR_ALREADY_EXISTS');
});

test('RN-BKO-021: resending the invitation of the titular revokes the earlier one, which stops working', function (): void {
    $first = IdentityInput::inviteTitular($this->clinic);
    $second = IdentityInput::inviteTitular($this->clinic, ['email' => 'maria.correta@sorriso.example']);

    $error = Violated::error(fn () => IdentityInput::accept($first));
    $audit = InTenant::run($this->clinic, fn () => DB::table('shared.audit_log')->where('action', 'identity.invitation_revoked')->first());

    expect($error->errorCode)->toBe('INVITATION_REVOKED')
        ->and($error->kind)->toBe(ErrorKind::BusinessRule)
        ->and(app(InspectInvitation::class)->handle($second)->email)->toBe('maria.correta@sorriso.example')
        ->and($audit->actor_id)->toBe(AsOperator::ID)
        ->and(IdentityInput::accept($second))->toBeInstanceOf(Uuid::class);
});

test('T-099: inviting the titular needs an operator of the backoffice', function (): void {
    $error = Violated::error(fn () => app(InviteTitular::class)->handle(IdentityInput::titular($this->clinic)));

    expect($error->errorCode)->toBe('OPERATOR_REQUIRED')
        ->and($error->kind)->toBe(ErrorKind::NotAllowed)
        ->and($this->mailer->letters)->toBe([]);
});

test('RN-IAM-011: an e-mail that already logs in, in any clinic and whatever the case, cannot be invited nor accepted', function (): void {
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));
    $pending = IdentityInput::inviteTitular($other);
    IdentityInput::accept(IdentityInput::inviteTitular($this->clinic));

    $error = Violated::error(fn () => AsOperator::run(fn () => app(InviteTitular::class)->handle(IdentityInput::titular($other, ['email' => 'MARIA.TELES@Sorriso.Example']))));

    expect($error->errorCode)->toBe('EMAIL_IN_USE')
        ->and($error->kind)->toBe(ErrorKind::Conflict)
        // Invited before the e-mail was taken elsewhere: refused at acceptance (RN-IAM-019).
        ->and(Violated::error(fn () => IdentityInput::accept($pending))->errorCode)->toBe('EMAIL_IN_USE')
        ->and(InTenant::run($other, fn (): int => DB::table('identity.users')->count()))->toBe(0);
});

test('RN-IAM-019: the same e-mail invited by two clinics becomes a user of only the first that accepts', function (): void {
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));
    $here = IdentityInput::inviteTitular($this->clinic);
    $there = IdentityInput::inviteTitular($other);

    IdentityInput::accept($there);

    expect(Violated::error(fn () => IdentityInput::accept($here))->errorCode)->toBe('EMAIL_IN_USE');
});

test('RN-IAM-010: a user of the clinic invites a collaborator, without agenda colour or CRO', function (): void {
    $titular = IdentityInput::accept(IdentityInput::inviteTitular($this->clinic));

    $collaborator = IdentityInput::accept(IdentityInput::inviteCollaborator($this->clinic, $titular));
    $user = InTenant::run($this->clinic, fn () => app(UserRepository::class)->get($collaborator));
    $letter = $this->mailer->last();

    expect($user->isTitular())->toBeFalse()
        ->and($user->profile()->kind)->toBe(UserKind::Collaborator)
        ->and($user->profile()->agendaColor)->toBeNull()
        ->and($letter->titular)->toBeFalse()
        ->and($letter->clinicName)->toBe('Clínica Sorriso')
        ->and(InTenant::run($this->clinic, fn () => DB::table('identity.invitations')->where('is_titular', false)->value('invited_by')))->toBe($titular->value);
});

test('RN-IAM-001: a user of another clinic cannot invite into this one: the inviter is not found', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');

    $actor = IdentityInput::actor($other['clinic'], $other['user']);

    $error = Violated::error(fn () => InTenant::run($this->clinic, fn () => app(InviteUser::class)->handle(IdentityInput::collaborator($actor))));

    expect($error->errorCode)->toBe('USER_NOT_FOUND')
        ->and($error->kind)->toBe(ErrorKind::NotFound)
        ->and($this->mailer->letters)->toHaveCount(1);
});

test('RN-GER-008: an invitation with broken fields reports all of them, before looking for the clinic', function (): void {
    $error = Violated::fields(fn () => AsOperator::run(fn () => app(InviteTitular::class)->handle(IdentityInput::titular(new Uuid('01936a00-0000-7000-8000-0000000000ff'), [
        'email' => 'sem-arroba',
        'name' => '',
        'kind' => 'admin',
    ]))));

    expect($error)->toBe([
        ['EMAIL_INVALID', 'email'],
        ['PERSON_NAME_REQUIRED', 'name'],
        ['USER_KIND_INVALID', 'kind'],
    ])->and($this->mailer->letters)->toBe([]);
});

test('RN-IAM-003: the titular of a clinic that does not exist cannot be invited', function (): void {
    $error = Violated::error(fn () => AsOperator::run(fn () => app(InviteTitular::class)->handle(IdentityInput::titular(new Uuid('01936a00-0000-7000-8000-0000000000ff')))));

    expect($error->errorCode)->toBe('CLINIC_NOT_FOUND')
        ->and($error->kind)->toBe(ErrorKind::NotFound);
});

test('RN-IAM-001: users and invitations of a clinic are invisible from another clinic and without tenant', function (): void {
    $mine = IdentityInput::accept(IdentityInput::inviteTitular($this->clinic));
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');

    $error = Violated::error(fn () => InTenant::run($other['clinic'], fn () => app(UserRepository::class)->get($mine)));

    expect($error->errorCode)->toBe('USER_NOT_FOUND')
        ->and(InTenant::run($other['clinic'], fn (): array => [DB::table('identity.users')->count(), DB::table('identity.invitations')->count()]))->toBe([1, 1])
        ->and(InTenant::run($this->clinic, fn (): array => [DB::table('identity.users')->count(), DB::table('identity.invitations')->count()]))->toBe([1, 1])
        ->and([DB::table('identity.users')->count(), DB::table('identity.invitations')->count()])->toBe([0, 0]);
});

test('ADR-0004: without a tenant the repositories fail closed before reaching the database', function (): void {
    expect(fn () => app(UserRepository::class)->hasTitular())->toThrow(TenantNotResolved::class);
});

test('ADR-0001: two acceptances of the same link at once: the second one fails on the version', function (): void {
    $token = IdentityInput::inviteTitular($this->clinic);
    $hash = hash('sha256', $token);
    $hasher = app(PasswordHasher::class);

    // Another request accepts the link while this one hashes the password (version 1 → 2).
    app()->instance(PasswordHasher::class, new readonly class($hasher, $hash) implements PasswordHasher
    {
        public function __construct(private PasswordHasher $inner, private string $tokenHash) {}

        public function hash(string $password): PasswordHash
        {
            DB::table('identity.invitations')->where('token_hash', $this->tokenHash)->update(['version' => 2]);

            return $this->inner->hash($password);
        }

        public function verify(string $password, ?PasswordHash $hash): bool
        {
            return $this->inner->verify($password, $hash);
        }
    });

    expect(Violated::error(fn () => IdentityInput::accept($token))->errorCode)->toBe('VERSION_CONFLICT')
        ->and(InTenant::run($this->clinic, fn (): int => DB::table('identity.users')->count()))->toBe(0);
});
