<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\IdentityAccess\Application\ChangeUserKind\ChangeUserKind;
use OdontoApp\IdentityAccess\Application\ChangeUserKind\ChangeUserKindCommand;
use OdontoApp\IdentityAccess\Application\InviteUser\InviteUser;
use OdontoApp\IdentityAccess\Application\Permissions\ChangeUserPermissions;
use OdontoApp\IdentityAccess\Application\Permissions\ChangeUserPermissionsCommand;
use OdontoApp\IdentityAccess\Application\Permissions\GetMyPermissions;
use OdontoApp\IdentityAccess\Application\Permissions\GetUserPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\IdentityAccess\Domain\UserKind;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresPermissionStore;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresUserRepository;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Tenancy\InTenant;
use Tests\TestCase;

mutates(
    ChangeUserPermissions::class,
    ChangeUserKind::class,
    GetUserPermissions::class,
    GetMyPermissions::class,
    PostgresPermissionStore::class,
    PostgresUserRepository::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-13 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];
    $this->collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $this->keys = app(PermissionCatalog::class)->keys();

    $this->grantsOf = fn ($userId): array => InTenant::run($this->clinic, fn (): array => DB::table('identity.user_permissions')
        ->where('user_id', $userId->value)->orderBy('permission_key')->pluck('permission_key')->all());
    $this->set = function ($manager, $target, array $permissions): void {
        $actor = IdentityInput::actor($this->clinic, $manager);
        InTenant::run($this->clinic, fn () => app(ChangeUserPermissions::class)->handle(new ChangeUserPermissionsCommand($actor, $target, $permissions)));
    };
});

test('RN-IAM-021: every new user holds every key of the catalog, granted by nobody (CA-IAM-002)', function (): void {
    $sorted = $this->keys;
    sort($sorted);
    $row = InTenant::run($this->clinic, fn () => DB::table('identity.user_permissions')->where('user_id', $this->collaborator->value)->first());

    expect(($this->grantsOf)($this->collaborator))->toBe($sorted)
        ->and(($this->grantsOf)($this->titular))->toBe($sorted)
        ->and($row->granted_by)->toBeNull()
        ->and($row->clinic_id)->toBe($this->clinic->value)
        ->and(Timestamp::parse($row->granted_at)->format('Y-m-d H:i'))->toBe('2026-12-13 12:00');
});

test('RN-IAM-028: a change grants and revokes only the difference, each audited with who, for whom, which key and when', function (): void {
    $this->clock->advance('PT1H');

    ($this->set)($this->titular, $this->collaborator, ['users.view', 'patients.manage', 'users.view']);

    $audit = InTenant::run($this->clinic, fn (): array => DB::table('shared.audit_log')
        ->whereIn('action', ['identity.permission_granted', 'identity.permission_revoked'])->get()->all());
    $revoked = array_map(fn ($row): string => json_decode($row->metadata, true)['permission'], $audit);
    sort($revoked);
    $expected = array_values(array_diff($this->keys, ['patients.manage', 'users.view']));
    sort($expected);
    $one = array_values(array_filter($audit, fn ($row): bool => json_decode($row->metadata, true)['permission'] === 'patients.delete'))[0];

    expect(($this->grantsOf)($this->collaborator))->toBe(['patients.manage', 'users.view'])
        ->and($revoked)->toBe($expected)
        ->and(array_values(array_unique(array_map(fn ($row): string => $row->action, $audit))))->toBe(['identity.permission_revoked'])
        ->and($one->subject_type)->toBe('identity.user')
        ->and($one->subject_id)->toBe($this->collaborator->value)
        ->and($one->actor_id)->toBe($this->titular->value)
        ->and(Timestamp::parse($one->occurred_at)->format('Y-m-d H:i'))->toBe('2026-12-13 13:00');

    $this->clock->advance('PT1H');
    ($this->set)($this->titular, $this->collaborator, ['users.view', 'users.create']);

    $granted = InTenant::run($this->clinic, fn () => DB::table('identity.user_permissions')->where('user_id', $this->collaborator->value)->where('permission_key', 'users.create')->first());
    $last = InTenant::run($this->clinic, fn (): array => DB::table('shared.audit_log')->where('occurred_at', '>=', '2026-12-13 14:00:00+00')->orderBy('action')->get()->all());

    expect(($this->grantsOf)($this->collaborator))->toBe(['users.create', 'users.view'])
        ->and($granted->granted_by)->toBe($this->titular->value)
        ->and(array_map(fn ($row): array => [$row->action, json_decode($row->metadata, true)['permission']], $last))->toBe([
            ['identity.permission_granted', 'users.create'],
            ['identity.permission_revoked', 'patients.manage'],
        ]);
});

test('RN-IAM-028: setting the same keys again changes nothing and audits nothing', function (): void {
    ($this->set)($this->titular, $this->collaborator, $this->keys);

    expect(InTenant::run($this->clinic, fn (): int => DB::table('shared.audit_log')->where('action', 'like', 'identity.permission_%')->count()))->toBe(0);
});

test('RN-IAM-028: an empty list revokes every key', function (): void {
    ($this->set)($this->titular, $this->collaborator, []);

    expect(($this->grantsOf)($this->collaborator))->toBe([]);
});

test('RN-GER-008: unknown keys are reported all at once, by position, and nothing changes', function (): void {
    expect(Violated::fields(fn () => ($this->set)($this->titular, $this->collaborator, ['users.view', 'plans.fly', 'NÃO É CHAVE'])))->toBe([
        ['PERMISSION_UNKNOWN', 'permissions.1'],
        ['PERMISSION_UNKNOWN', 'permissions.2'],
    ])->and(($this->grantsOf)($this->collaborator))->toHaveCount(20);
});

test('RN-IAM-022: a Professional changes a Collaborator\'s permissions; a Collaborator nobody\'s (CA-IAM-004)', function (): void {
    $professional = IdentityInput::professionalOf($this->clinic, $this->titular);
    $other = IdentityInput::collaboratorOf($this->clinic, $this->titular, 'outra.recepcao@sorriso.example');

    ($this->set)($professional, $this->collaborator, ['users.view']);
    $error = Violated::error(fn () => ($this->set)($this->collaborator, $other, []));

    expect(($this->grantsOf)($this->collaborator))->toBe(['users.view'])
        ->and($error->errorCode)->toBe('PERMISSION_MANAGEMENT_NOT_ALLOWED')
        ->and($error->kind)->toBe(ErrorKind::NotAllowed)
        ->and(Violated::error(fn () => ($this->set)($professional, $this->titular, []))->errorCode)->toBe('PERMISSION_CHANGE_NOT_ALLOWED')
        ->and(($this->grantsOf)($other))->toHaveCount(20);
});

test('RN-IAM-001: a user of another clinic is not found, before any prerogative is checked', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');

    $error = Violated::error(fn () => ($this->set)($this->titular, $other['user'], []));

    expect($error->errorCode)->toBe('USER_NOT_FOUND')
        ->and($error->kind)->toBe(ErrorKind::NotFound)
        ->and(InTenant::run($other['clinic'], fn (): int => DB::table('identity.user_permissions')->where('user_id', $other['user']->value)->count()))->toBe(20);
});

test('RN-IAM-020: inviting needs users.create; without it the invitation is refused with FORBIDDEN', function (): void {
    ($this->set)($this->titular, $this->collaborator, ['users.view']);
    $actor = IdentityInput::actor($this->clinic, $this->collaborator);
    $mailer = IdentityInput::mailer();
    $sent = count($mailer->letters);

    $error = Violated::error(fn () => InTenant::run($this->clinic, fn () => app(InviteUser::class)->handle(IdentityInput::collaborator($actor, ['email' => 'nova@sorriso.example']))));

    expect($error->errorCode)->toBe('FORBIDDEN')
        ->and($error->reasons[0]->details)->toBe(['missing_permission' => 'users.create'])
        ->and($mailer->letters)->toHaveCount($sent)
        ->and(InTenant::run($this->clinic, fn (): int => DB::table('identity.invitations')->where('email', 'nova@sorriso.example')->count()))->toBe(0);
});

test('RN-IAM-029: the permissions of a user are read with users.view; the titular holds every key', function (): void {
    ($this->set)($this->titular, $this->collaborator, ['users.view', 'patients.manage']);
    $actor = IdentityInput::actor($this->clinic, $this->collaborator);

    $own = InTenant::run($this->clinic, fn () => app(GetUserPermissions::class)->handle($actor, $this->collaborator));
    $titular = InTenant::run($this->clinic, fn () => app(GetUserPermissions::class)->handle($actor, $this->titular));
    $mine = InTenant::run($this->clinic, fn () => app(GetMyPermissions::class)->handle($actor));

    expect([$own->userId, $own->titular, $own->permissions])->toBe([$this->collaborator->value, false, ['patients.manage', 'users.view']])
        ->and([$own->mayChangePermissions, $own->mayChangeKind])->toBe([false, false])
        ->and([$titular->mayChangePermissions, $titular->mayChangeKind])->toBe([false, false])
        ->and([$titular->titular, $titular->permissions])->toBe([true, $this->keys])
        ->and($mine)->toBe(['patients.manage', 'users.view']);

    ($this->set)($this->titular, $this->collaborator, ['patients.manage']);

    expect(Violated::error(fn () => InTenant::run($this->clinic, fn () => app(GetUserPermissions::class)->handle($actor, $this->titular)))->errorCode)->toBe('FORBIDDEN');
});

test('RN-IAM-024: a Collaborator becomes a Professional with an agenda colour and CRO, audited', function (): void {
    $actor = IdentityInput::actor($this->clinic, $this->titular);
    $this->clock->advance('P1D');

    InTenant::run($this->clinic, fn () => app(ChangeUserKind::class)->handle(new ChangeUserKindCommand($actor, $this->collaborator, 'professional', 'yellow', '777', 'MG')));

    $user = InTenant::run($this->clinic, fn () => app(UserRepository::class)->get($this->collaborator));
    $audit = InTenant::run($this->clinic, fn () => DB::table('shared.audit_log')->where('action', 'identity.user_kind_changed')->first());

    expect($user->profile()->kind)->toBe(UserKind::Professional)
        ->and($user->profile()->name->value)->toBe('Joana Lima')
        ->and($user->profile()->agendaColor?->value)->toBe('yellow')
        ->and([$user->profile()->cro?->number, $user->profile()->cro?->state->value])->toBe(['777', 'MG'])
        ->and($user->version())->toBe(2)
        ->and($user->updatedAt()->format('Y-m-d H:i'))->toBe('2026-12-14 12:00')
        ->and($audit->subject_id)->toBe($this->collaborator->value)
        ->and($audit->actor_id)->toBe($this->titular->value)
        ->and(json_decode($audit->metadata, true))->toEqual(['from' => 'collaborator', 'to' => 'professional']);
});

test('RN-IAM-024: a Professional becomes a Collaborator, losing agenda colour and CRO; a Professional cannot do it to another', function (): void {
    $professional = IdentityInput::professionalOf($this->clinic, $this->titular);
    $other = IdentityInput::professionalOf($this->clinic, $this->titular, 'outro.dentista@sorriso.example');
    $titular = IdentityInput::actor($this->clinic, $this->titular);
    $byProfessional = IdentityInput::actor($this->clinic, $professional);

    InTenant::run($this->clinic, fn () => app(ChangeUserKind::class)->handle(new ChangeUserKindCommand($titular, $professional, 'collaborator')));
    $row = InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $professional->value)->first());
    $error = Violated::error(fn () => InTenant::run($this->clinic, fn () => app(ChangeUserKind::class)->handle(new ChangeUserKindCommand($byProfessional, $other, 'collaborator'))));

    expect([$row->kind, $row->agenda_color, $row->cro_number, $row->cro_state])->toBe(['collaborator', null, null, null])
        // The actor was a Professional when the Actor was built; the stored kind decides now.
        ->and($error->errorCode)->toBe('USER_KIND_CHANGE_NOT_ALLOWED');
});

test('RN-IAM-016: a Professional needs an agenda colour; the profile errors come all at once', function (): void {
    $actor = IdentityInput::actor($this->clinic, $this->titular);

    expect(Violated::fields(fn () => InTenant::run($this->clinic, fn () => app(ChangeUserKind::class)->handle(
        new ChangeUserKindCommand($actor, $this->collaborator, 'admin', 'pink'),
    ))))->toBe([
        ['USER_KIND_INVALID', 'kind'],
        ['AGENDA_COLOR_INVALID', 'agenda_color'],
    ])->and(Violated::fields(fn () => InTenant::run($this->clinic, fn () => app(ChangeUserKind::class)->handle(
        new ChangeUserKindCommand($actor, $this->collaborator, 'professional'),
    ))))->toBe([['AGENDA_COLOR_REQUIRED', 'agenda_color']]);
});

test('ADR-0004: identity.user_permissions belongs to odonto_migrator; odonto_app reads, inserts and deletes, never updates', function (): void {
    $db = DB::connection(TestCase::MIGRATOR);
    $table = 'identity.user_permissions';

    expect($db->scalar('select pg_get_userbyid(relowner) from pg_class where oid = ?::regclass', [$table]))->toBe('odonto_migrator');

    foreach (['SELECT' => true, 'INSERT' => true, 'DELETE' => true, 'UPDATE' => false, 'TRUNCATE' => false] as $privilege => $granted) {
        expect($db->scalar('select has_table_privilege(?, ?, ?)', ['odonto_app', $table, $privilege]))->toBe($granted);
    }
});

test('RN-IAM-001: the grants of a clinic are invisible from another, and none can be written there', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');

    expect(InTenant::run($other['clinic'], fn (): int => DB::table('identity.user_permissions')->where('user_id', $this->collaborator->value)->count()))->toBe(0)
        ->and(DB::table('identity.user_permissions')->count())->toBe(0)
        ->and(fn () => InTenant::run($other['clinic'], fn () => DB::table('identity.user_permissions')->insert([
            'clinic_id' => $this->clinic->value,
            'user_id' => $this->collaborator->value,
            'permission_key' => 'users.view',
            'granted_at' => '2026-12-13 12:00:00+00',
        ])))->toThrow(QueryException::class, 'row-level security');
});
