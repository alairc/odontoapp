<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Scheduling\Application\Preferences\AgendaPreferencesView;
use OdontoApp\Scheduling\Application\Preferences\GetAgendaPreferences;
use OdontoApp\Scheduling\Application\Preferences\SaveAgendaPreferences;
use OdontoApp\Scheduling\Domain\AgendaPreferences;
use OdontoApp\Scheduling\Infrastructure\Persistence\PostgresAgendaPreferencesRepository;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\AgendaPreferencesController;
use OdontoApp\Scheduling\Interfaces\Http\Controllers\SaveAgendaPreferencesController;
use OdontoApp\Scheduling\Interfaces\Http\Requests\AgendaPreferencesRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * What each user last chose on the agenda, kept on the server (RN-AGE-042,
 * RN-AGE-046, T-154): the view, the day, the professional and the
 * professionals side by side.
 */

mutates(
    AgendaPreferences::class,
    AgendaPreferencesView::class,
    GetAgendaPreferences::class,
    SaveAgendaPreferences::class,
    PostgresAgendaPreferencesRepository::class,
    AgendaPreferencesController::class,
    SaveAgendaPreferencesController::class,
    AgendaPreferencesRequest::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-20 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rafael = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->save = fn (array $body): TestResponse => $this->putJson('/api/v1/agenda-preferences', $body);
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
});

test('RN-AGE-042: before any choice the agenda opens on the week; the week and the professional chosen are kept for the user', function (): void {
    $this->getJson('/api/v1/agenda-preferences')->assertOk()->assertExactJson(['data' => ['view' => 'week', 'date' => null, 'professional_id' => null, 'side_by_side' => []]]);

    $chosen = ['view' => 'week', 'date' => '2027-01-06', 'professional_id' => $this->rafael->value, 'side_by_side' => []];
    ($this->save)($chosen)->assertOk()->assertExactJson(['data' => $chosen]);
    $this->getJson('/api/v1/agenda-preferences')->assertOk()->assertExactJson(['data' => $chosen]);

    ($this->save)(['view' => 'day', 'date' => null, 'professional_id' => null, 'side_by_side' => []])->assertOk();
    $this->getJson('/api/v1/agenda-preferences')->assertExactJson(['data' => ['view' => 'day', 'date' => null, 'professional_id' => null, 'side_by_side' => []]]);

    $row = InTenant::run($this->clinic, static fn () => DB::table('scheduling.agenda_preferences')->sole());
    expect($row->user_id)->toBe($this->maria->value)
        ->and(new DateTimeImmutable($row->updated_at))->toEqual(new DateTimeImmutable('2026-12-20 12:00:00+00:00'));

    ($this->as)($this->rafael);
    $this->getJson('/api/v1/agenda-preferences')->assertJsonPath('data.view', 'week');
});

test('RN-AGE-046: the professionals side by side are kept in the order chosen, a repeated one once, at most 10', function (): void {
    $response = ($this->save)(['view' => 'side_by_side', 'date' => '2027-01-04', 'professional_id' => null, 'side_by_side' => [$this->rafael->value, $this->maria->value, $this->rafael->value]])->assertOk();

    expect($response->json('data.side_by_side'))->toBe([$this->rafael->value, $this->maria->value])
        ->and($this->getJson('/api/v1/agenda-preferences')->json('data.side_by_side'))->toBe([$this->rafael->value, $this->maria->value]);

    $eleven = array_map(static fn (int $n): string => '0193b4c2-0000-7000-8000-'.sprintf('%012d', $n), range(1, 11));
    expect(($this->codes)(($this->save)(['view' => 'side_by_side', 'side_by_side' => $eleven])->assertUnprocessable()))->toBe([['PROFESSIONALS_TOO_MANY', 'side_by_side']])
        ->and(($this->save)(['view' => 'side_by_side', 'side_by_side' => [...$eleven, $eleven[0]]])->json('violations.0.message'))->toBe('Escolha no máximo 10 profissionais.');

    expect(array_column(($this->codes)(($this->save)(['view' => 'side_by_side', 'side_by_side' => array_slice($eleven, 0, 10)])), 0))->not->toContain('PROFESSIONALS_TOO_MANY');
});

test('RN-AGE-042: every broken field comes back at once; a collaborator, a professional of another clinic or an unknown one has no agenda', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $stranger = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'titular.outra@clinica.example');
    ($this->as)($this->maria);

    expect(($this->codes)(($this->save)(['view' => 'month', 'date' => '06/01/2027', 'professional_id' => 'abc', 'side_by_side' => ['xyz']])->assertUnprocessable()))->toBe([
        ['AGENDA_VIEW_INVALID', 'view'],
        ['DATE_INVALID', 'date'],
        ['UUID_INVALID', 'professional_id'],
        ['UUID_INVALID', 'side_by_side.0'],
    ])->and(($this->codes)(($this->save)(['view' => 'week', 'professional_id' => $joana->value, 'side_by_side' => [$this->maria->value, $stranger['user']->value, '0193b4c2-0000-7000-8000-00000000dead']])->assertUnprocessable()))->toBe([
        ['PROFESSIONAL_NOT_FOUND', 'professional_id'],
        ['PROFESSIONAL_NOT_FOUND', 'side_by_side.1'],
        ['PROFESSIONAL_NOT_FOUND', 'side_by_side.2'],
    ])->and(($this->codes)(($this->save)(['date' => '2027-01-04'])->assertUnprocessable()))->toBe([['REQUIRED', 'view'], ['PRESENT', 'side_by_side']])
        ->and(InTenant::run($this->clinic, static fn (): int => DB::table('scheduling.agenda_preferences')->count()))->toBe(0);
});

test('RN-AGE-047: a professional removed after being chosen drops out of the preferences', function (): void {
    ($this->save)(['view' => 'side_by_side', 'date' => null, 'professional_id' => $this->rafael->value, 'side_by_side' => [$this->rafael->value, $this->maria->value]])->assertOk();

    $this->deleteJson("/api/v1/users/{$this->rafael->value}")->assertNoContent();

    $this->getJson('/api/v1/agenda-preferences')->assertOk()->assertExactJson(['data' => ['view' => 'side_by_side', 'date' => null, 'professional_id' => null, 'side_by_side' => [$this->maria->value]]]);
});

test('RN-AGE-048: each member keeps their own preferences, without a permission', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->putJson("/api/v1/users/{$joana->value}/permissions", ['permissions' => []])->assertNoContent();
    ($this->as)($joana);

    ($this->save)(['view' => 'day', 'date' => '2027-01-04', 'professional_id' => $this->maria->value, 'side_by_side' => []])->assertOk();
    $this->getJson('/api/v1/agenda-preferences')->assertJsonPath('data.professional_id', $this->maria->value);

    ($this->as)($this->maria);
    $this->getJson('/api/v1/agenda-preferences')->assertJsonPath('data.professional_id', null);
});
