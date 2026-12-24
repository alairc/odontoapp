<?php

declare(strict_types=1);

use OdontoApp\IdentityAccess\Application\ListProfessionals\ListProfessionals;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ListProfessionalsController;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;

/*
 * The professionals of the clinic for the pickers of the other screens
 * (RN-PAC-009, T-151): every member reads them, only the name and the colour.
 */

mutates(ListProfessionals::class, ListProfessionalsController::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-19 10:00:00', 'America/Sao_Paulo'));
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
});

test('RN-PAC-009: the list has the active professionals of the clinic, by name, without e-mail or CRO', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->titular, 'rafael@clinica.example');
    $collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $removed = IdentityInput::professionalOf($this->clinic, $this->titular, 'removido@clinica.example');
    ($this->as)($this->titular);
    $this->deleteJson("/api/v1/users/{$removed->value}")->assertNoContent();

    $found = $this->getJson('/api/v1/professionals')->assertOk()->json('data');
    $ids = array_column($found, 'user_id');

    expect($ids)->toContain($rafael->value)
        ->not->toContain($collaborator->value)
        ->not->toContain($removed->value)
        ->and(array_keys($found[0]))->toBe(['user_id', 'name', 'agenda_color']);

    $names = array_column($found, 'name');
    $sorted = $names;
    sort($sorted);
    expect($names)->toBe($sorted);
});

test('RN-PAC-009: a member without users.view reads the professionals', function (): void {
    $rafael = IdentityInput::professionalOf($this->clinic, $this->titular, 'rafael@clinica.example');
    $collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    $keys = array_values(array_diff(($this->as)($this->titular)->getJson('/api/v1/me/permissions')->json('data'), ['users.view']));
    $this->putJson("/api/v1/users/{$collaborator->value}/permissions", ['permissions' => $keys])->assertNoContent();

    ($this->as)($collaborator);
    $this->getJson('/api/v1/users')->assertForbidden();
    expect($this->getJson('/api/v1/professionals')->assertOk()->json('data.*.user_id'))->toContain($rafael->value);
});

test('RN-GER-002: the professionals of another clinic are never listed (S-02)', function (): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    $stranger = IdentityInput::professionalOf($other['clinic'], $other['user'], 'rui.outra@clinica.example');
    ($this->as)($this->titular);

    expect($this->getJson('/api/v1/professionals')->json('data.*.user_id'))->not->toContain($stranger->value);
});

test('RN-PAC-009: logged out, the professionals answer 401', function (): void {
    $this->getJson('/api/v1/professionals')->assertUnauthorized();
});
