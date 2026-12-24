<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ChangeUserKindController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ChangeUserPermissionsController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\InviteUserController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\MyPermissionsController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\PermissionCatalogController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\UserPermissionsController;
use OdontoApp\IdentityAccess\Interfaces\Http\Middleware\StartAuthorizationScope;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;

/*
 * The permission routes over HTTP (ADR-0015 §4): the catalog, the user's own
 * keys, and the changes of permissions and kind, with the codes of the
 * prerogative rules (CA-IAM-004, CA-IAM-005).
 */

mutates(
    MyPermissionsController::class,
    PermissionCatalogController::class,
    UserPermissionsController::class,
    ChangeUserPermissionsController::class,
    ChangeUserKindController::class,
    InviteUserController::class,
    StartAuthorizationScope::class,
);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-13 09:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->titular = $this->account['user'];
    $this->collaborator = IdentityInput::collaboratorOf($this->account['clinic'], $this->titular);
    $this->professional = IdentityInput::professionalOf($this->account['clinic'], $this->titular);
    $this->as = fn ($user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
});

test('RN-IAM-021: GET /me/permissions lists every key of a new user, in catalog order', function (): void {
    $keys = ($this->as)($this->collaborator)->getJson('/api/v1/me/permissions')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->json('data');

    expect($keys)->toHaveCount(20)->toContain('users.view', 'users.create', 'plans.delete_any');
});

test('RN-IAM-029: GET /permissions lists the catalog grouped by area, with the descriptions', function (): void {
    $areas = ($this->as)($this->collaborator)->getJson('/api/v1/permissions')->assertOk()->json('data');
    $users = collect($areas)->firstWhere('area', 'Usuários');

    expect(collect($areas)->sum(fn (array $area): int => count($area['permissions'])))->toBe(20)
        ->and($users['permissions'][0])->toBe(['key' => 'users.view', 'description' => 'Ver usuários da conta']);
});

test('RN-IAM-010: POST /users/invitations invites a person and answers 201 with the invitation', function (): void {
    ($this->as)($this->titular)->postJson('/api/v1/users/invitations', [
        'email' => 'ana.recepcao@sorriso.example',
        'name' => 'Ana Souza',
        'kind' => 'collaborator',
    ])->assertCreated()->assertJsonStructure(['data' => ['invitation_id']]);
});

test('RN-IAM-028: PUT /users/{user}/permissions sets the keys, which GET /users/{user}/permissions then shows', function (): void {
    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->collaborator->value}/permissions", ['permissions' => ['users.view']])
        ->assertNoContent();

    ($this->as)($this->titular)->getJson("/api/v1/users/{$this->collaborator->value}/permissions")
        ->assertOk()
        ->assertExactJson(['data' => [
            'user_id' => $this->collaborator->value,
            'titular' => false,
            'permissions' => ['users.view'],
            'may_change_permissions' => true,
            'may_change_kind' => true,
        ]]);
});

test('RN-IAM-022: GET /users/{user}/permissions tells the viewer whether they may change the permissions and the kind', function (): void {
    $flags = fn ($viewer, $target): array => ($this->as)($viewer)
        ->getJson("/api/v1/users/{$target->value}/permissions")
        ->assertOk()
        ->json('data');

    expect($flags($this->professional, $this->collaborator))->toMatchArray(['may_change_permissions' => true, 'may_change_kind' => true])
        ->and($flags($this->professional, $this->titular))->toMatchArray(['titular' => true, 'may_change_permissions' => false, 'may_change_kind' => false])
        ->and($flags($this->collaborator, $this->professional))->toMatchArray(['may_change_permissions' => false, 'may_change_kind' => false])
        ->and($flags($this->titular, $this->titular))->toMatchArray(['may_change_permissions' => false, 'may_change_kind' => true]);
});

test('RN-IAM-028: an unknown key fails with PERMISSION_UNKNOWN on its position', function (): void {
    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->collaborator->value}/permissions", ['permissions' => ['users.view', 'patients.fly']])
        ->assertStatus(422)
        ->assertJsonPath('violations.0.field', 'permissions.1')
        ->assertJsonPath('violations.0.code', 'PERMISSION_UNKNOWN');
});

test('RN-IAM-028: the list of permissions is required', function (): void {
    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->collaborator->value}/permissions", [])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED');
});

test('CA-IAM-004: a collaborator who changes the permissions of another user gets PERMISSION_MANAGEMENT_NOT_ALLOWED', function (): void {
    ($this->as)($this->collaborator)->putJson("/api/v1/users/{$this->professional->value}/permissions", ['permissions' => []])
        ->assertForbidden()
        ->assertJsonPath('code', 'PERMISSION_MANAGEMENT_NOT_ALLOWED');
});

test('CA-IAM-005: changing one\'s own permissions or the titular\'s fails with PERMISSION_CHANGE_NOT_ALLOWED', function (): void {
    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->titular->value}/permissions", ['permissions' => []])
        ->assertForbidden()
        ->assertJsonPath('code', 'PERMISSION_CHANGE_NOT_ALLOWED');

    ($this->as)($this->professional)->putJson("/api/v1/users/{$this->titular->value}/permissions", ['permissions' => []])
        ->assertForbidden()
        ->assertJsonPath('code', 'PERMISSION_CHANGE_NOT_ALLOWED');
});

test('CA-IAM-003: a revoked key holds on the next request of the same user, without a new login (S-09)', function (): void {
    $uri = "/api/v1/users/{$this->titular->value}/permissions";
    ($this->as)($this->collaborator)->getJson($uri)->assertOk();

    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->collaborator->value}/permissions", ['permissions' => []])->assertNoContent();

    ($this->as)($this->collaborator)->getJson($uri)
        ->assertForbidden()
        ->assertJsonPath('code', 'FORBIDDEN')
        ->assertJsonPath('reasons.0.code', 'MISSING_PERMISSION')
        ->assertJsonPath('reasons.0.missing_permission', 'users.view');
});

test('RN-IAM-024: PUT /users/{user}/kind turns a collaborator into a Professional', function (): void {
    ($this->as)($this->titular)->putJson("/api/v1/users/{$this->collaborator->value}/kind", [
        'kind' => 'professional',
        'agenda_color' => 'red',
        'cro_number' => '67890',
        'cro_state' => 'MG',
    ])->assertNoContent();

    expect(IdentityInput::actor($this->account['clinic'], $this->collaborator)->professional)->toBeTrue();
});

test('RN-IAM-024: a collaborator who changes the kind of another user gets USER_KIND_CHANGE_NOT_ALLOWED', function (): void {
    ($this->as)($this->collaborator)->putJson("/api/v1/users/{$this->professional->value}/kind", ['kind' => 'collaborator'])
        ->assertForbidden()
        ->assertJsonPath('code', 'USER_KIND_CHANGE_NOT_ALLOWED');
});

test('ADR-0015: the permission routes require a session', function (string $method, string $uri): void {
    $this->json($method, $uri)->assertUnauthorized();
})->with([
    ['GET', '/api/v1/me/permissions'],
    ['GET', '/api/v1/permissions'],
    ['POST', '/api/v1/users/invitations'],
]);
