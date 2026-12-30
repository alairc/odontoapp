<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\IdentityAccess\Application\ListUsers\ListUsers;
use OdontoApp\IdentityAccess\Application\ListUsers\PendingInvitationView;
use OdontoApp\IdentityAccess\Application\ManageInvitation\CancelInvitation;
use OdontoApp\IdentityAccess\Application\ManageInvitation\ResendInvitation;
use OdontoApp\IdentityAccess\Application\Port\CredentialDirectory;
use OdontoApp\IdentityAccess\Application\Port\TitularRoster;
use OdontoApp\IdentityAccess\Application\RemoveUser\ReactivateUser;
use OdontoApp\IdentityAccess\Application\RemoveUser\RemoveUser;
use OdontoApp\IdentityAccess\Application\UpdateUserProfile\UpdateUserProfile;
use OdontoApp\IdentityAccess\Domain\InvitationRepository;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\IdentityAccess\Domain\UserRemoval;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresMemberDirectory;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresTitularRoster;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresUserRepository;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\CancelInvitationController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ListUsersController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ReactivateUserController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\RemoveUserController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ResendInvitationController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\UpdateUserProfileController;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * The users screen over HTTP: the list with the open invitations, removing and
 * bringing back a user (RN-IAM-015, RN-IAM-036, D-057), and canceling or
 * resending an invitation.
 */

mutates(
    User::class,
    UserRemoval::class,
    ListUsers::class,
    RemoveUser::class,
    ReactivateUser::class,
    CancelInvitation::class,
    ResendInvitation::class,
    PendingInvitationView::class,
    PostgresMemberDirectory::class,
    PostgresUserRepository::class,
    PostgresTitularRoster::class,
    ListUsersController::class,
    RemoveUserController::class,
    ReactivateUserController::class,
    CancelInvitationController::class,
    ResendInvitationController::class,
    UpdateUserProfile::class,
    UpdateUserProfileController::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-15 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    $this->mailer = IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];
    $this->collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $this->professional = IdentityInput::professionalOf($this->clinic, $this->titular);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->audit = fn (string $action): array => InTenant::run($this->clinic, fn (): array => DB::table('shared.audit_log')->where('action', $action)->get()->all());
});

test('RN-IAM-036: GET /users lists the titular first, then the users by name, and the open invitations', function (): void {
    $invitation = IdentityInput::pendingInvitationOf($this->clinic, $this->titular, 'bia.financeiro@sorriso.example');

    $data = ($this->as)($this->collaborator)->getJson('/api/v1/users')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->json('data');

    expect(array_column($data['users'], 'name'))->toBe(['Maria Teles', 'Joana Lima', 'Rui Almeida'])
        ->and($data['users'][0])->toMatchArray(['titular' => true, 'kind' => 'professional', 'agenda_color' => 'blue', 'cro_number' => '12345', 'cro_state' => 'SP', 'removed_at' => null])
        ->and($data['users'][1])->toMatchArray(['user_id' => $this->collaborator->value, 'email' => 'joana.recepcao@sorriso.example', 'titular' => false, 'kind' => 'collaborator', 'agenda_color' => null, 'joined_at' => '2026-12-15T12:00:00.000Z'])
        ->and($data['invitations'])->toBe([[
            'invitation_id' => $invitation->value,
            'name' => 'Joana Lima',
            'email' => 'bia.financeiro@sorriso.example',
            'kind' => 'collaborator',
            'issued_at' => '2026-12-15T12:00:00.000Z',
            'expires_at' => '2026-12-18T12:00:00.000Z',
            'expired' => false,
        ]]);
});

test('RN-IAM-036: GET /users tells the viewer whom they may remove and bring back (T-132)', function (): void {
    $flags = fn (Uuid $viewer): array => collect(($this->as)($viewer)->getJson('/api/v1/users')->json('data.users'))
        ->mapWithKeys(fn (array $user): array => [$user['user_id'] => [$user['may_remove'], $user['may_reactivate']]])
        ->all();

    expect($flags($this->titular))->toBe([
        $this->titular->value => [false, false],
        $this->collaborator->value => [true, false],
        $this->professional->value => [true, false],
    ])->and($flags($this->professional))->toBe([
        $this->titular->value => [false, false],
        $this->collaborator->value => [true, false],
        $this->professional->value => [false, false],
    ])->and($flags($this->collaborator))->toBe([
        $this->titular->value => [false, false],
        $this->collaborator->value => [false, false],
        $this->professional->value => [false, false],
    ]);

    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->collaborator->value}")->assertNoContent();

    expect($flags($this->titular)[$this->collaborator->value])->toBe([false, true])
        ->and($flags($this->professional)[$this->collaborator->value])->toBe([false, false]);
});

test('RN-IAM-010: an invitation past its 72 h shows as expired until it is resent or canceled', function (): void {
    IdentityInput::pendingInvitationOf($this->clinic, $this->titular, 'bia.financeiro@sorriso.example');
    $this->clock->advance('PT72H');

    expect(($this->as)($this->titular)->getJson('/api/v1/users')->json('data.invitations.0.expired'))->toBeTrue();
});

test('RN-IAM-015: removing a user deactivates them: the list marks them, login and session stop, the e-mail stays reserved', function (): void {
    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->collaborator->value}")->assertNoContent();

    $users = ($this->as)($this->titular)->getJson('/api/v1/users')->json('data.users');
    $removed = collect($users)->firstWhere('user_id', $this->collaborator->value);
    $credentials = app(CredentialDirectory::class);

    expect($removed['removed_at'])->toBe('2026-12-15T12:00:00.000Z')
        ->and($credentials->findByUserId($this->collaborator))->toBeNull()
        ->and($credentials->findByEmail(new Email('joana.recepcao@sorriso.example')))->toBeNull()
        ->and($credentials->emailInUse(new Email('joana.recepcao@sorriso.example')))->toBeTrue()
        ->and(($this->audit)('identity.user_removed'))->toHaveCount(1);

    ($this->as)($this->titular)->postJson('/api/v1/users/invitations', ['email' => 'joana.recepcao@sorriso.example', 'name' => 'Joana Lima', 'kind' => 'collaborator'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'EMAIL_IN_USE');
});

test('RN-NOT-006: when the e-mail of an invitation does not go out, the answer says so and the invitation stays open', function (): void {
    $mailer = IdentityInput::mailer();
    $mailer->works = false;

    $id = ($this->as)($this->titular)->postJson('/api/v1/users/invitations', ['email' => 'paula.recepcao@sorriso.example', 'name' => 'Paula Reis', 'kind' => 'collaborator'])
        ->assertCreated()->assertJsonPath('data.emailed', false)->json('data.invitation_id');

    $mailer->works = true;
    ($this->as)($this->titular)->postJson("/api/v1/users/invitations/{$id}/resend")->assertCreated()->assertJsonPath('data.emailed', true);
});

test('RN-IAM-036: a removed user cannot log in; the answer is the same as a wrong password', function (): void {
    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->collaborator->value}")->assertNoContent();
    app('auth')->forgetGuards();

    $this->withHeader('Origin', (string) config('app.url'))->withCredentials()
        ->postJson('/api/v1/auth/login', ['email' => 'joana.recepcao@sorriso.example', 'password' => IdentityInput::PASSWORD])
        ->assertStatus(422)
        ->assertJsonPath('code', 'INVALID_CREDENTIALS');
});

test('RN-IAM-036: a removed user is no member of the backoffice roster and never becomes the titular', function (): void {
    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->professional->value}")->assertNoContent();

    $members = InTenant::run($this->clinic, fn (): array => app(TitularRoster::class)->members());

    expect(array_map(fn ($member): string => $member->userId->value, $members))->toBe([$this->titular->value, $this->collaborator->value]);
});

test('RN-IAM-036: who may not remove whom answers 403 USER_REMOVAL_NOT_ALLOWED', function (string $actor, string $target, string $message): void {
    ($this->as)($this->{$actor})->deleteJson("/api/v1/users/{$this->{$target}->value}")
        ->assertForbidden()
        ->assertJsonPath('code', 'USER_REMOVAL_NOT_ALLOWED')
        ->assertJsonPath('detail', $message);
})->with([
    'oneself' => ['collaborator', 'collaborator', 'Ninguém remove o próprio usuário.'],
    'the titular' => ['professional', 'titular', 'O titular da conta não pode ser removido.'],
    'a professional, by a collaborator' => ['collaborator', 'professional', 'Só o titular remove um profissional.'],
]);

test('RN-IAM-036: a professional removes a collaborator and the titular removes a professional', function (): void {
    ($this->as)($this->professional)->deleteJson("/api/v1/users/{$this->collaborator->value}")->assertNoContent();
    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->professional->value}")->assertNoContent();
});

test('RN-IAM-036: removing twice answers 409 USER_ALREADY_REMOVED', function (): void {
    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->collaborator->value}")->assertNoContent();

    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->collaborator->value}")
        ->assertStatus(409)
        ->assertJsonPath('code', 'USER_ALREADY_REMOVED');
});

test('RN-IAM-036: the titular brings a removed user back, who logs in again with the permissions they had', function (): void {
    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->collaborator->value}/permissions", ['permissions' => ['users.view']])->assertNoContent();
    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->collaborator->value}")->assertNoContent();

    ($this->as)($this->titular)->postJson("/api/v1/users/{$this->collaborator->value}/reactivation")->assertNoContent();

    expect(app(CredentialDirectory::class)->findByUserId($this->collaborator))->not->toBeNull()
        ->and(($this->as)($this->titular)->getJson('/api/v1/users')->json('data.users.1.removed_at'))->toBeNull()
        ->and(($this->as)($this->titular)->getJson("/api/v1/users/{$this->collaborator->value}/permissions")->json('data.permissions'))->toBe(['users.view'])
        ->and(($this->audit)('identity.user_reactivated'))->toHaveCount(1);
});

test('RN-IAM-036: only the titular brings a user back; an active user answers USER_NOT_REMOVED', function (): void {
    ($this->as)($this->titular)->deleteJson("/api/v1/users/{$this->collaborator->value}")->assertNoContent();

    ($this->as)($this->professional)->postJson("/api/v1/users/{$this->collaborator->value}/reactivation")
        ->assertForbidden()
        ->assertJsonPath('code', 'USER_REACTIVATION_NOT_ALLOWED');

    ($this->as)($this->titular)->postJson("/api/v1/users/{$this->professional->value}/reactivation")
        ->assertStatus(409)
        ->assertJsonPath('code', 'USER_NOT_REMOVED');
});

test('RN-IAM-036: canceling an invitation stops its link and takes it off the list', function (): void {
    $token = IdentityInput::inviteCollaborator($this->clinic, $this->titular, ['email' => 'bia.financeiro@sorriso.example']);
    $invitation = $this->mailer->last()->invitationId;

    ($this->as)($this->collaborator)->deleteJson("/api/v1/users/invitations/{$invitation->value}")->assertNoContent();

    expect(($this->as)($this->titular)->getJson('/api/v1/users')->json('data.invitations'))->toBe([])
        ->and(($this->audit)('identity.invitation_canceled'))->toHaveCount(1);

    $this->postJson('/api/v1/invitations/accept', ['token' => $token, 'password' => IdentityInput::PASSWORD, 'password_confirmation' => IdentityInput::PASSWORD])
        ->assertStatus(422)
        ->assertJsonPath('code', 'INVITATION_REVOKED');
});

test('RN-IAM-010: resending an invitation mails a new link for 72 h with the same data; the old link stops working', function (): void {
    $old = IdentityInput::inviteCollaborator($this->clinic, $this->titular, ['email' => 'bia.financeiro@sorriso.example', 'name' => 'Bia Nunes']);
    $oldId = $this->mailer->last()->invitationId;
    $this->clock->advance('PT80H');

    $newId = ($this->as)($this->titular)->postJson("/api/v1/users/invitations/{$oldId->value}/resend")
        ->assertCreated()
        ->json('data.invitation_id');
    $letter = $this->mailer->last();

    expect($letter->invitationId->value)->toBe($newId)->not->toBe($oldId->value)
        ->and($letter->email)->toBe('bia.financeiro@sorriso.example')
        ->and($letter->name)->toBe('Bia Nunes')
        ->and($letter->token)->not->toBe($old)
        ->and(($this->as)($this->titular)->getJson('/api/v1/users')->json('data.invitations.*.invitation_id'))->toBe([$newId]);

    $this->postJson('/api/v1/invitations/accept', ['token' => $old, 'password' => IdentityInput::PASSWORD, 'password_confirmation' => IdentityInput::PASSWORD])
        ->assertJsonPath('code', 'INVITATION_REVOKED');
    $this->postJson('/api/v1/invitations/accept', ['token' => $letter->token, 'password' => IdentityInput::PASSWORD, 'password_confirmation' => IdentityInput::PASSWORD])
        ->assertCreated();
});

test('RN-IAM-036: an accepted invitation cannot be canceled nor resent', function (): void {
    IdentityInput::accept(IdentityInput::inviteCollaborator($this->clinic, $this->titular, ['email' => 'bia.financeiro@sorriso.example']));
    $accepted = $this->mailer->last()->invitationId;

    ($this->as)($this->titular)->deleteJson("/api/v1/users/invitations/{$accepted->value}")->assertStatus(409)->assertJsonPath('code', 'INVITATION_ALREADY_USED');
    ($this->as)($this->titular)->postJson("/api/v1/users/invitations/{$accepted->value}/resend")->assertStatus(409)->assertJsonPath('code', 'INVITATION_ALREADY_USED');
});

test('RN-BKO-021: the titular invitation belongs to the backoffice and reads as not found to the clinic', function (): void {
    $clinic = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::cnpj(7)]));
    IdentityInput::inviteTitular($clinic, ['email' => 'novo.titular@sorriso.example']);
    $titularInvitation = $this->mailer->last()->invitationId;

    InTenant::run($clinic, fn () => ResendInvitation::memberInvitation(app(InvitationRepository::class), $titularInvitation));
})->throws(DomainException::class, 'Convite não encontrado.');

test('RN-IAM-016: with users.edit, the name, agenda colour and CRO of a professional change; kind and e-mail stay', function (): void {
    ($this->as)($this->collaborator)->putJson("/api/v1/users/{$this->professional->value}/profile", [
        'name' => 'Rui Almeida Costa',
        'agenda_color' => 'dark_green',
        'cro_number' => '99887',
        'cro_state' => 'MG',
    ])->assertNoContent();

    $rui = collect(($this->as)($this->titular)->getJson('/api/v1/users')->json('data.users'))->firstWhere('user_id', $this->professional->value);

    expect($rui)->toMatchArray([
        'name' => 'Rui Almeida Costa',
        'email' => 'rui.dentista@sorriso.example',
        'kind' => 'professional',
        'agenda_color' => 'dark_green',
        'cro_number' => '99887',
        'cro_state' => 'MG',
    ])->and(($this->audit)('identity.user_profile_updated'))->toHaveCount(1);
});

test('RN-IAM-016: a collaborator has only a name; colour and CRO are refused, every field at once', function (): void {
    $fields = ($this->as)($this->titular)->putJson("/api/v1/users/{$this->collaborator->value}/profile", [
        'name' => 'J',
        'agenda_color' => 'red',
        'cro_number' => '123',
    ])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->json('violations.*.code');

    expect($fields)->toContain('PROFESSIONAL_ONLY')->and(count($fields))->toBeGreaterThanOrEqual(3);

    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->collaborator->value}/profile", ['name' => 'Joana Lima Souza'])->assertNoContent();
    expect(collect(($this->as)($this->titular)->getJson('/api/v1/users')->json('data.users'))->firstWhere('user_id', $this->collaborator->value)['name'])
        ->toBe('Joana Lima Souza');
});

test('RN-IAM-016: a professional without a colour answers AGENDA_COLOR_REQUIRED', function (): void {
    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->professional->value}/profile", ['name' => 'Rui Almeida'])
        ->assertStatus(422)
        ->assertJsonPath('violations.0.code', 'AGENDA_COLOR_REQUIRED');
});
