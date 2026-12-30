<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Infrastructure\Exams\ClinicExamStorage;
use OdontoApp\ClinicalRecords\Infrastructure\Exams\PlanExamStorageQuotas;
use OdontoApp\IdentityAccess\Application\ChangeUserKind\ChangeUserKind;
use OdontoApp\IdentityAccess\Application\InviteUser\InviteUser;
use OdontoApp\IdentityAccess\Application\ManageInvitation\ResendInvitation;
use OdontoApp\IdentityAccess\Application\Plan\SeatGuard;
use OdontoApp\IdentityAccess\Application\Port\SeatCounter;
use OdontoApp\IdentityAccess\Application\RemoveUser\ReactivateUser;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresSeats;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ShowPlanUsage\ShowPlanUsage;
use OdontoApp\Subscriptions\Infrastructure\PostgresClinicLimits;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\PlanUsageController;
use Tests\Support\ClinicalRecords\ExamFileInput;
use Tests\Support\ClinicalRecords\ExamRequestInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The limits of the plan over HTTP (RN-ASS-007 to RN-ASS-012). Maria Teles is
 * the titular and a Professional: 1 dentist and 1 user from the start.
 */

mutates(
    SeatGuard::class,
    PostgresSeats::class,
    InviteUser::class,
    ResendInvitation::class,
    ReactivateUser::class,
    ChangeUserKind::class,
    PostgresClinicLimits::class,
    ShowPlanUsage::class,
    PlanUsageController::class,
    PlanExamStorageQuotas::class,
    ClinicExamStorage::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-30 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->plan = fn (?int $professionals, ?int $users, ?int $gigabytes = null) => PlanInput::hire($this->clinic, ['maxProfessionals' => $professionals, 'maxUsers' => $users, 'maxExamStorageGb' => $gigabytes]);
    $this->invite = fn (string $kind, string $email = 'novo@sorriso.example'): TestResponse => ($this->as)($this->maria)->postJson('/api/v1/users/invitations', [
        'name' => 'Pessoa Nova', 'email' => $email, 'kind' => $kind, 'agenda_color' => $kind === 'professional' ? 'red' : null,
    ]);
    $this->usage = fn (): array => ($this->as)($this->maria)->getJson('/api/v1/subscription/usage')->assertOk()->json('data');
    $this->full = static function (TestResponse $response, string ...$limits): void {
        expect($response->assertUnprocessable()->json('code'))->toBe('PLAN_LIMIT_REACHED')
            ->and(array_column($response->json('reasons'), 'limit'))->toBe($limits);
    };
});

test('RN-ASS-007: inviting a Professional above the limit is refused, and the pending invitation already counts (CA-ASS-007)', function (): void {
    ($this->plan)(2, null);

    ($this->invite)('professional')->assertCreated();
    ($this->full)(($this->invite)('professional', 'outro@sorriso.example'), 'professionals');
    ($this->invite)('collaborator', 'outro@sorriso.example')->assertCreated();

    expect(InTenant::run($this->clinic, fn (): int => DB::table('identity.invitations')->where('is_titular', false)->count()))->toBe(2);
});

test('RN-ASS-008: inviting anyone above the limit of users is refused; both limits come together', function (): void {
    ($this->plan)(1, 2);

    ($this->invite)('collaborator')->assertCreated();
    ($this->full)(($this->invite)('collaborator', 'outro@sorriso.example'), 'users');
    ($this->full)(($this->invite)('professional', 'outro@sorriso.example'), 'professionals', 'users');
});

test('RN-ASS-008: an accepted invitation keeps one seat; a canceled or expired one frees it', function (): void {
    ($this->plan)(null, 2);
    $invitation = ($this->invite)('collaborator')->json('data.invitation_id');
    ($this->as)($this->maria)->deleteJson("/api/v1/users/invitations/{$invitation}")->assertNoContent();
    expect(($this->usage)()['users']['used'])->toBe(1);

    ($this->invite)('collaborator', 'segundo@sorriso.example')->assertCreated();
    $this->clock->advance('PT71H59M59S');
    expect(($this->usage)()['users']['used'])->toBe(2);
    $this->clock->advance('PT1S');
    expect(($this->usage)()['users']['used'])->toBe(1);

    IdentityInput::collaboratorOf($this->clinic, $this->maria);
    expect(($this->usage)()['users']['used'])->toBe(2);
    ($this->full)(($this->invite)('collaborator', 'terceiro@sorriso.example'), 'users');
});

test('RN-ASS-008: a pending invitation is sent again with the plan full; an expired one needs a free seat', function (): void {
    ($this->plan)(null, 2);
    $resend = fn (string $id): TestResponse => ($this->as)($this->maria)->postJson("/api/v1/users/invitations/{$id}/resend");
    $first = ($this->invite)('collaborator')->json('data.invitation_id');
    $second = $resend($first)->assertSuccessful()->json('data.invitation_id');

    $this->clock->advance('PT72H');
    ($this->invite)('collaborator', 'segundo@sorriso.example')->assertCreated();

    ($this->full)($resend($second), 'users');
    expect(InTenant::run($this->clinic, fn () => DB::table('identity.invitations')->where('invitation_id', $second)->value('revoked_at')))->toBeNull();
});

test('RN-ASS-007: a collaborator becomes a Professional only with a seat of dentist; the way back is always free', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->plan)(2, 3);
    $kind = fn (Uuid $user, string $kind): TestResponse => ($this->as)($this->maria)->putJson("/api/v1/users/{$user->value}/kind", ['kind' => $kind, 'agenda_color' => $kind === 'professional' ? 'red' : null]);

    ($this->full)($kind($joana, 'professional'), 'professionals');
    $kind($rui, 'professional')->assertSuccessful();
    $kind($rui, 'collaborator')->assertSuccessful();
    $kind($joana, 'professional')->assertSuccessful();
    expect(($this->usage)()['professionals']['used'])->toBe(2);
});

test('RN-ASS-007: a removed collaborator changes kind without a seat, and needs it to come back', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    ($this->as)($this->maria)->deleteJson("/api/v1/users/{$joana->value}")->assertNoContent();
    ($this->plan)(1, 3);

    $this->putJson("/api/v1/users/{$joana->value}/kind", ['kind' => 'professional', 'agenda_color' => 'red'])->assertSuccessful();
    ($this->full)($this->postJson("/api/v1/users/{$joana->value}/reactivation"), 'professionals');
});

test('RN-ASS-008: bringing a removed user back takes a seat', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    ($this->as)($this->maria)->deleteJson("/api/v1/users/{$joana->value}")->assertNoContent();
    ($this->plan)(null, 2);
    $invitation = ($this->invite)('collaborator')->json('data.invitation_id');

    ($this->full)($this->postJson("/api/v1/users/{$joana->value}/reactivation"), 'users');
    expect(InTenant::run($this->clinic, fn () => DB::table('identity.users')->where('user_id', $joana->value)->value('deactivated_at')))->not->toBeNull();

    $this->deleteJson("/api/v1/users/invitations/{$invitation}")->assertNoContent();
    $this->postJson("/api/v1/users/{$joana->value}/reactivation")->assertSuccessful();
});

test('RN-ASS-010: a plan smaller than the use keeps everyone, and blocks only additions until the use is below it', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    ($this->plan)(1, 2);

    expect(($this->usage)())->toMatchArray([
        'professionals' => ['used' => 2, 'limit' => 1, 'near_limit' => true],
        'users' => ['used' => 3, 'limit' => 2, 'near_limit' => true],
    ]);
    ($this->as)($rui)->getJson('/api/v1/me')->assertOk();
    ($this->full)(($this->invite)('collaborator'), 'users');

    ($this->as)($this->maria)->deleteJson("/api/v1/users/{$joana->value}")->assertNoContent();
    ($this->full)(($this->invite)('collaborator'), 'users');
    $this->deleteJson("/api/v1/users/{$rui->value}")->assertNoContent();
    ($this->invite)('collaborator')->assertCreated();
});

test('RN-ASS-009: the quota of the exams is the one of the plan, removed files included (CA-ASS-007)', function (): void {
    ($this->plan)(null, null, 1);
    $request = ExamRequestInput::stored($this->clinic, AppointmentInput::patient($this->clinic), $this->maria);
    $size = strlen(ExamFileInput::png());
    InTenant::run($this->clinic, fn () => DB::table('clinical.exam_storage_usage')->insert(['clinic_id' => $this->clinic->value, 'used_bytes' => 1_073_741_824 - $size + 1]));
    ($this->as)($this->maria);

    $refused = $this->call('POST', "/api/v1/exam-requests/{$request->value}/files", [], [], ['file' => ExamFileInput::upload()], ['HTTP_ACCEPT' => 'application/json']);

    ($this->full)($refused, 'exam_storage');
    expect($refused->json('detail'))->toBe('O armazenamento de exames da clínica chegou ao limite de 1 GB. Para enviar mais arquivos, o titular da conta pode pedir a troca de plano.')
        ->and($this->getJson('/api/v1/exam-storage')->json('data'))->toBe(['used_bytes' => 1_073_741_824 - $size + 1, 'limit_bytes' => 1_073_741_824, 'limit' => '1 GB'])
        ->and(($this->usage)()['exam_storage'])->toBe(['used_bytes' => 1_073_741_824 - $size + 1, 'limit_bytes' => 1_073_741_824, 'near_limit' => true]);
});

test('RN-ASS-004: a plan with every limit empty refuses nothing', function (): void {
    ($this->plan)(null, null);
    ($this->invite)('professional')->assertCreated();

    expect(($this->usage)())->toBe([
        'professionals' => ['used' => 2, 'limit' => null, 'near_limit' => false],
        'users' => ['used' => 2, 'limit' => null, 'near_limit' => false],
        'exam_storage' => ['used_bytes' => 0, 'limit_bytes' => null, 'near_limit' => false],
    ])
        ->and($this->getJson('/api/v1/exam-storage')->json('data'))->toBe(['used_bytes' => 0, 'limit_bytes' => null, 'limit' => null]);
});

test('RN-ASS-012: an account without a plan has users without limit and the 5 GB it had (D-094)', function (): void {
    ($this->invite)('professional')->assertCreated();

    expect(($this->usage)())->toBe([
        'professionals' => ['used' => 2, 'limit' => null, 'near_limit' => false],
        'users' => ['used' => 2, 'limit' => null, 'near_limit' => false],
        'exam_storage' => ['used_bytes' => 0, 'limit_bytes' => 5 * 1_073_741_824, 'near_limit' => false],
    ]);
});

test('RN-ASS-007: without a plan, a collaborator becomes a Professional freely', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    ($this->as)($this->maria)->putJson("/api/v1/users/{$joana->value}/kind", ['kind' => 'professional', 'agenda_color' => 'red'])->assertSuccessful();
    expect(($this->usage)()['professionals']['used'])->toBe(2);
});

test('RN-ASS-008: an addition holds the seats of its clinic until the transaction ends, so two never pass the limit together', function (): void {
    $held = fn (): bool => (bool) DB::selectOne("SELECT EXISTS (
        SELECT 1 FROM pg_locks, (SELECT hashtextextended(?, 0) AS key) k
         WHERE locktype = 'advisory' AND pid = pg_backend_pid() AND granted
           AND ((classid::bigint << 32) | objid::bigint) = k.key) AS held", ['identity.seats:'.$this->clinic->value])->held;

    [$before, $after] = InTenant::run($this->clinic, fn (): array => DB::transaction(function () use ($held): array {
        $before = $held();
        app(SeatCounter::class)->countForUpdate();

        return [$before, $held()];
    }));

    expect($before)->toBeFalse()
        ->and($after)->toBeTrue();
});

test('RN-ASS-012: only the titular sees the use of the plan', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    ($this->as)($joana)->getJson('/api/v1/subscription/usage')->assertForbidden()->assertJsonPath('code', 'SUBSCRIPTION_TITULAR_ONLY');
});

test('ADR-0004: the application reads only the subscription of its clinic, never its price, and changes none', function (): void {
    ($this->plan)(3, 4);
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));
    PlanInput::hire($other);

    expect(InTenant::run($this->clinic, fn (): array => DB::table('subscriptions.subscriptions')->pluck('clinic_id')->all()))->toBe([$this->clinic->value])
        ->and(DB::table('subscriptions.subscriptions')->count())->toBe(0)
        ->and(array_keys((array) DB::table('subscriptions.plan_version_limits')->first()))->toBe(['plan_id', 'number', 'max_professionals', 'max_users', 'max_exam_storage_gb']);
});

test('ADR-0004: the application cannot write the subscriptions', function (string $sql): void {
    expect(fn () => InTenant::run($this->clinic, fn () => DB::statement($sql)))->toThrow(QueryException::class, 'permission denied');
})->with([
    'update subscriptions.subscriptions set plan_version = 2',
    'delete from subscriptions.subscriptions',
    'insert into subscriptions.subscriptions default values',
]);

test('RN-IAM-001: the plan and the people of another clinic never count', function (): void {
    ($this->plan)(3, 4);
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra.titular@clinica.example');
    IdentityInput::collaboratorOf($other['clinic'], $other['user'], 'colega@clinica.example');
    IdentityInput::pendingInvitationOf($other['clinic'], $other['user'], 'convidada@clinica.example');

    expect(($this->usage)()['users'])->toBe(['used' => 1, 'limit' => 4, 'near_limit' => false])
        ->and(($this->as)($other['user'])->getJson('/api/v1/subscription/usage')->json('data.users'))->toBe(['used' => 3, 'limit' => null, 'near_limit' => false]);
});
