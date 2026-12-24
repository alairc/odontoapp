<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Application\Authorization\EffectivePermissions;
use OdontoApp\IdentityAccess\Application\Authorization\PermissionAuthorizer;
use OdontoApp\IdentityAccess\Application\Authorization\PlannedModulePermissions;
use OdontoApp\IdentityAccess\Application\Authorization\RequestGrants;
use OdontoApp\IdentityAccess\Application\Permissions\GetPermissionCatalog;
use OdontoApp\IdentityAccess\Application\Port\PermissionStore;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\GrantedPermissions;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionDefinition;
use OdontoApp\IdentityAccess\Contracts\Authorization\ResourceRule;
use OdontoApp\IdentityAccess\Contracts\Authorization\ResourceRules;
use OdontoApp\IdentityAccess\Contracts\Permissions;
use OdontoApp\IdentityAccess\Domain\PermissionManagement;
use OdontoApp\IdentityAccess\Domain\User;
use OdontoApp\IdentityAccess\Domain\ValueObject\MemberProfile;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\IdentityAccess\Members;
use Tests\Support\IdentityAccess\Violated;

mutates(
    User::class,
    Permission::class,
    PermissionDefinition::class,
    PermissionCatalog::class,
    GrantedPermissions::class,
    ResourceRules::class,
    Permissions::class,
    PlannedModulePermissions::class,
    PermissionAuthorizer::class,
    RequestGrants::class,
    EffectivePermissions::class,
    GetPermissionCatalog::class,
    PermissionManagement::class,
);

beforeEach(function (): void {
    // In-memory grants that count the reads, to prove one read per request.
    $this->store = new class implements PermissionStore
    {
        /** @var array<string, list<string>> */
        public array $grants = [];

        public int $reads = 0;

        public function grantedTo(Uuid $userId): array
        {
            $this->reads++;

            return $this->grants[$userId->value] ?? [];
        }

        public function grant(Uuid $userId, array $keys, ?Uuid $grantedBy, DateTimeImmutable $at): void
        {
            $this->grants[$userId->value] = [...($this->grants[$userId->value] ?? []), ...$keys];
        }

        public function revoke(Uuid $userId, array $keys): void
        {
            $this->grants[$userId->value] = array_values(array_diff($this->grants[$userId->value] ?? [], $keys));
        }
    };
    $this->catalog = Members::catalog();
    $this->rules = new ResourceRules;
    $this->grants = new RequestGrants($this->store);
    $this->authorizer = new PermissionAuthorizer($this->catalog, $this->grants, $this->rules);
    $this->collaborator = Members::actor(Members::collaborator());
});

test('RN-IAM-030: the v1 catalog has exactly the 20 keys of PRD-001 §2.3, in the order of the screen', function (): void {
    expect(Members::catalog()->keys())->toBe([
        'patients.manage', 'patients.delete',
        'schedule.manage', 'schedule.configure',
        'clinical.view', 'clinical.write', 'clinical.documents',
        'plans.view', 'plans.create', 'plans.edit_any', 'plans.delete_any', 'plans.change_responsible',
        'payments.manage', 'reports.financial',
        'reports.view',
        'catalog.manage',
        'users.view', 'users.create', 'users.edit', 'users.delete',
    ]);
});

test('RN-IAM-030: a key is <area>.<action> in lower case; anything else is a programming error', function (string $key): void {
    expect(fn () => new Permission($key))->toThrow(InvalidArgumentException::class, $key);
})->with(['users', 'Users.view', 'users.', '.view', 'users.view.all', 'users.view_', 'users.edit-any', 'users. view', "users.view\n"]);

test('RN-IAM-030: a key is declared once in the catalog', function (): void {
    expect(fn () => Members::catalog()->declare(new PermissionDefinition('users.view', 'Usuários', 'De novo')))
        ->toThrow(InvalidArgumentException::class, 'users.view');
});

test('ADR-0015: the catalog knows its keys and refuses to describe one it does not have', function (): void {
    expect($this->catalog->has(new Permission('plans.view')))->toBeTrue()
        ->and($this->catalog->has(new Permission('plans.fly')))->toBeFalse()
        ->and($this->catalog->definition(new Permission('users.create'))->description)->toBe('Convidar usuários')
        ->and(fn () => $this->catalog->definition(new Permission('plans.fly')))->toThrow(InvalidArgumentException::class, 'plans.fly');
});

test('RN-IAM-029: the catalog is grouped by the area shown on screen, not by the key prefix', function (): void {
    $areas = (new GetPermissionCatalog($this->catalog))->handle();

    expect(array_map(fn ($area): array => [$area->label, array_map(fn ($d): string => $d->permission->key, $area->permissions)], $areas))->toBe([
        ['Pacientes', ['patients.manage', 'patients.delete']],
        ['Agenda', ['schedule.manage', 'schedule.configure']],
        ['Prontuário', ['clinical.view', 'clinical.write', 'clinical.documents']],
        ['Planos', ['plans.view', 'plans.create', 'plans.edit_any', 'plans.delete_any', 'plans.change_responsible']],
        ['Financeiro', ['payments.manage', 'reports.financial']],
        ['Relatórios', ['reports.view']],
        ['Catálogos', ['catalog.manage']],
        ['Usuários', ['users.view', 'users.create', 'users.edit', 'users.delete']],
    ]);
});

test('RN-IAM-014: the titular passes every check, even with no grant at all', function (string $key): void {
    $this->authorizer->check(Members::actor(Members::titular()), new Permission($key));

    expect($this->store->reads)->toBe(0);
})->with(fn (): array => Members::catalog()->keys());

test('RN-IAM-020: a user with the grant passes; without it gets FORBIDDEN naming the missing permission', function (): void {
    $this->store->grants[$this->collaborator->userId->value] = ['users.view'];

    $this->authorizer->check($this->collaborator, new Permission('users.view'));
    $error = Violated::error(fn () => $this->authorizer->check($this->collaborator, new Permission('users.create')));

    expect($error->errorCode)->toBe('FORBIDDEN')
        ->and($error->kind)->toBe(ErrorKind::NotAllowed)
        ->and($error->getMessage())->toBe('Você não tem permissão para esta ação.')
        ->and(array_map(fn ($reason): array => $reason->toArray(), $error->reasons))->toBe([[
            'code' => 'MISSING_PERMISSION',
            'message' => 'Falta a permissão “Convidar usuários”.',
            'missing_permission' => 'users.create',
        ]]);
});

test('ADR-0015: checking a key outside the catalog is a programming error, even for the titular', function (): void {
    expect(fn () => $this->authorizer->check(Members::actor(Members::titular()), new Permission('plans.fly')))
        ->toThrow(InvalidArgumentException::class, 'plans.fly');
});

test('RN-IAM-027: the grants are read once per request, and read again after a change in it', function (): void {
    $this->store->grants[$this->collaborator->userId->value] = ['users.view', 'users.create'];

    $this->authorizer->check($this->collaborator, new Permission('users.view'));
    $this->authorizer->check($this->collaborator, new Permission('users.create'));
    expect($this->store->reads)->toBe(1);

    $this->store->revoke($this->collaborator->userId, ['users.create']);
    $this->grants->forget($this->collaborator->userId);

    expect(fn () => $this->authorizer->check($this->collaborator, new Permission('users.create')))->toThrow(DomainException::class)
        ->and($this->store->reads)->toBe(2);
});

test('ADR-0015 §4: a resource rule of the owner module lets the user through without the permission', function (): void {
    $this->store->grants[$this->collaborator->userId->value] = ['plans.view'];
    $plan = (object) ['responsible' => $this->collaborator->userId->value];
    // Like RN-IAM-025: the responsible edits their own plan with plans.view only.
    $this->rules->register(new class implements ResourceRule
    {
        public function allows(Actor $actor, Permission $permission, object $resource, GrantedPermissions $granted): bool
        {
            return $permission->key === 'plans.edit_any'
                && $granted->has(new Permission('plans.view'))
                && ($resource->responsible ?? null) === $actor->userId->value;
        }
    });

    $this->authorizer->check($this->collaborator, new Permission('plans.edit_any'), $plan);

    expect(fn () => $this->authorizer->check($this->collaborator, new Permission('plans.edit_any'), (object) ['responsible' => 'outra']))->toThrow(DomainException::class)
        ->and(fn () => $this->authorizer->check($this->collaborator, new Permission('plans.edit_any')))->toThrow(DomainException::class)
        ->and(fn () => $this->authorizer->check($this->collaborator, new Permission('plans.delete_any'), $plan))->toThrow(DomainException::class);
});

test('ADR-0015 §4: every rule is asked until one lets the user through', function (): void {
    $no = new class implements ResourceRule
    {
        public function allows(Actor $actor, Permission $permission, object $resource, GrantedPermissions $granted): bool
        {
            return false;
        }
    };
    $yes = new class implements ResourceRule
    {
        public function allows(Actor $actor, Permission $permission, object $resource, GrantedPermissions $granted): bool
        {
            return true;
        }
    };
    $this->rules->register($no);
    $this->rules->register($yes);

    $this->authorizer->check($this->collaborator, new Permission('plans.edit_any'), new stdClass);

    expect($this->rules->all())->toBe([$no, $yes]);
});

test('RN-IAM-029: the effective keys are the grants in catalog order, and every key for the titular', function (): void {
    $this->store->grants[$this->collaborator->userId->value] = ['users.create', 'patients.manage', 'gone.key'];
    $effective = new EffectivePermissions($this->catalog, $this->grants);

    expect($effective->of($this->collaborator->userId, false))->toBe(['patients.manage', 'users.create'])
        ->and($effective->of($this->collaborator->userId, true))->toBe($this->catalog->keys())
        ->and((new GrantedPermissions(['a.b', 'c.d']))->keys())->toBe(['a.b', 'c.d']);
});

test('RN-IAM-022: only the titular and Professionals change another user\'s permissions; a Professional\'s only the titular (D-031)', function (Closure $manager, Closure $target, ?string $code): void {
    $work = fn () => PermissionManagement::assertMayChangePermissions($manager(), $target());
    expect(PermissionManagement::mayChangePermissions($manager(), $target()))->toBe($code === null);

    if ($code === null) {
        $work();
        expect(true)->toBeTrue();

        return;
    }

    $error = Violated::error($work);
    expect($error->errorCode)->toBe($code)->and($error->kind)->toBe(ErrorKind::NotAllowed);
})->with([
    'titular → professional' => [fn () => Members::titular(), fn () => Members::professional(), null],
    'titular → collaborator' => [fn () => Members::titular(), fn () => Members::collaborator(), null],
    'professional → collaborator' => [fn () => Members::professional(), fn () => Members::collaborator(), null],
    'professional → other professional (D-031)' => [fn () => Members::professional(), fn () => Members::professional('004'), 'PERMISSION_MANAGEMENT_NOT_ALLOWED'],
    'collaborator → collaborator (CA-IAM-004)' => [fn () => Members::collaborator(), fn () => Members::collaborator('005'), 'PERMISSION_MANAGEMENT_NOT_ALLOWED'],
    'collaborator → professional' => [fn () => Members::collaborator(), fn () => Members::professional(), 'PERMISSION_MANAGEMENT_NOT_ALLOWED'],
    'professional → titular (CA-IAM-005)' => [fn () => Members::professional(), fn () => Members::titular(), 'PERMISSION_CHANGE_NOT_ALLOWED'],
    'collaborator → titular' => [fn () => Members::collaborator(), fn () => Members::titular(), 'PERMISSION_CHANGE_NOT_ALLOWED'],
    'titular → self (CA-IAM-005)' => [fn () => Members::titular(), fn () => Members::titular(), 'PERMISSION_CHANGE_NOT_ALLOWED'],
    'professional → self' => [fn () => Members::professional(), fn () => Members::professional(), 'PERMISSION_CHANGE_NOT_ALLOWED'],
    'collaborator → self' => [fn () => Members::collaborator(), fn () => Members::collaborator(), 'PERMISSION_CHANGE_NOT_ALLOWED'],
]);

test('RN-IAM-023: nobody changes their own permissions nor the titular\'s, with messages that say so', function (): void {
    expect(Violated::error(fn () => PermissionManagement::assertMayChangePermissions(Members::professional(), Members::professional()))->getMessage())
        ->toBe('Ninguém altera as próprias permissões.')
        ->and(Violated::error(fn () => PermissionManagement::assertMayChangePermissions(Members::professional(), Members::titular()))->getMessage())
        ->toBe('As permissões do titular não podem ser alteradas: ele tem todas, sempre.')
        ->and(Violated::error(fn () => PermissionManagement::assertMayChangePermissions(Members::collaborator(), Members::collaborator('005')))->getMessage())
        ->toBe('Só o titular e os profissionais alteram permissões de outros usuários.')
        ->and(Violated::error(fn () => PermissionManagement::assertMayChangePermissions(Members::professional(), Members::professional('004')))->getMessage())
        ->toBe('Só o titular altera as permissões de outro profissional.');
});

test('RN-IAM-024: only the titular and Professionals change a user\'s kind; a Professional\'s only the titular (D-031)', function (Closure $manager, Closure $target, ?string $code): void {
    $work = fn () => PermissionManagement::assertMayChangeKind($manager(), $target());
    expect(PermissionManagement::mayChangeKind($manager(), $target()))->toBe($code === null);

    if ($code === null) {
        $work();
        expect(true)->toBeTrue();

        return;
    }

    $error = Violated::error($work);
    expect($error->errorCode)->toBe($code)->and($error->kind)->toBe(ErrorKind::NotAllowed);
})->with([
    'titular → professional' => [fn () => Members::titular(), fn () => Members::professional(), null],
    'titular → collaborator' => [fn () => Members::titular(), fn () => Members::collaborator(), null],
    'titular → self' => [fn () => Members::titular(), fn () => Members::titular(), null],
    'professional → collaborator' => [fn () => Members::professional(), fn () => Members::collaborator(), null],
    'professional → other professional' => [fn () => Members::professional(), fn () => Members::professional('004'), 'USER_KIND_CHANGE_NOT_ALLOWED'],
    'professional → self' => [fn () => Members::professional(), fn () => Members::professional(), 'USER_KIND_CHANGE_NOT_ALLOWED'],
    'collaborator → collaborator' => [fn () => Members::collaborator(), fn () => Members::collaborator('005'), 'USER_KIND_CHANGE_NOT_ALLOWED'],
    'collaborator → self' => [fn () => Members::collaborator(), fn () => Members::collaborator(), 'USER_KIND_CHANGE_NOT_ALLOWED'],
]);

test('RN-IAM-024: the messages of a refused change of kind say who may do it', function (): void {
    expect(Violated::error(fn () => PermissionManagement::assertMayChangeKind(Members::collaborator(), Members::collaborator('005')))->getMessage())
        ->toBe('Só o titular e os profissionais mudam o tipo de um usuário.')
        ->and(Violated::error(fn () => PermissionManagement::assertMayChangeKind(Members::professional(), Members::professional('004')))->getMessage())
        ->toBe('Só o titular muda o tipo de um profissional.');
});

test('RN-IAM-024: changing the kind replaces the profile, keeps the name and stamps the time', function (): void {
    $user = Members::collaborator();
    $now = new DateTimeImmutable('2026-12-13 10:00:00');

    $user->changeKind(MemberProfile::fromInput('Pessoa Fictícia', 'professional', 'red', '67890', 'MG'), $now);

    expect($user->profile()->kind->value)->toBe('professional')
        ->and($user->profile()->agendaColor?->value)->toBe('red')
        ->and($user->updatedAt())->toBe($now)
        ->and($user->joinedAt())->toEqual(new DateTimeImmutable('2026-12-12 12:00:00'));
});

test('RN-IAM-024: a change of kind never renames the user', function (): void {
    $user = Members::collaborator();

    expect(fn () => $user->changeKind(MemberProfile::fromInput('Outra Pessoa', 'collaborator'), new DateTimeImmutable('2026-12-13 10:00:00')))
        ->toThrow(InvalidArgumentException::class, 'A change of kind keeps the name.')
        ->and($user->profile()->name->value)->toBe('Pessoa Fictícia');
});
