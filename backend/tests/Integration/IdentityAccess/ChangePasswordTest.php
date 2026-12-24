<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\IdentityAccess\Application\ChangePassword\ChangePassword;
use OdontoApp\IdentityAccess\Application\ChangePassword\ChangePasswordCommand;
use OdontoApp\IdentityAccess\Application\CurrentUser\GetCurrentUser;
use OdontoApp\IdentityAccess\Domain\UserRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\RecordingSessionAuthenticator;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Tenancy\InTenant;

mutates(ChangePassword::class, GetCurrentUser::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-12 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->session = RecordingSessionAuthenticator::bind();
    $this->change = fn (string $current = IdentityInput::PASSWORD, string $password = IdentityInput::NEW_PASSWORD, ?string $confirmation = null) => InTenant::run(
        $this->account['clinic'],
        fn () => app(ChangePassword::class)->handle(new ChangePasswordCommand($this->account['user'], $current, $password, $confirmation ?? $password)),
    );
});

test('RN-IAM-018: changing the password keeps this session and ends the others; it is audited', function (): void {
    $this->clock->advance('P1D');

    ($this->change)();

    $user = InTenant::run($this->account['clinic'], fn () => app(UserRepository::class)->get($this->account['user']));
    $audit = InTenant::run($this->account['clinic'], fn () => DB::table('shared.audit_log')->where('action', 'identity.password_changed')->first());

    expect(password_verify(IdentityInput::NEW_PASSWORD, $user->passwordHash()->value))->toBeTrue()
        ->and(password_verify(IdentityInput::PASSWORD, $user->passwordHash()->value))->toBeFalse()
        ->and($user->passwordChangedAt()->format('Y-m-d H:i'))->toBe('2026-12-13 12:00')
        ->and($user->version())->toBe(2)
        ->and($this->session->calls)->toBe(['refresh:'.$this->account['user']->value])
        ->and($audit->subject_id)->toBe($this->account['user']->value)
        ->and($audit->actor_id)->toBe($this->account['user']->value);
});

test('RN-IAM-012: a wrong current password and a weak new one are reported together, and nothing changes', function (): void {
    expect(Violated::fields(fn () => ($this->change)('errada', 'curta', 'outra')))->toBe([
        ['CURRENT_PASSWORD_INVALID', 'current_password'],
        ['PASSWORD_TOO_SHORT', 'password'],
        ['PASSWORD_CONFIRMATION_MISMATCH', 'password_confirmation'],
    ])->and($this->session->calls)->toBe([])
        ->and(InTenant::run($this->account['clinic'], fn () => app(UserRepository::class)->get($this->account['user'])->version()))->toBe(1);
});

test('RN-IAM-012: only a wrong current password is still refused', function (): void {
    expect(Violated::fields(fn () => ($this->change)('Sorriso#Teles2025')))->toBe([['CURRENT_PASSWORD_INVALID', 'current_password']]);
});

test('RN-IAM-001: a user is looked up only in the session clinic', function (): void {
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));

    $error = Violated::error(fn () => InTenant::run($other, fn () => app(ChangePassword::class)->handle(
        new ChangePasswordCommand($this->account['user'], IdentityInput::PASSWORD, IdentityInput::NEW_PASSWORD, IdentityInput::NEW_PASSWORD),
    )));

    expect($error->errorCode)->toBe('USER_NOT_FOUND')
        ->and(Violated::error(fn () => InTenant::run($other, fn () => app(GetCurrentUser::class)->handle($this->account['user'])))->errorCode)->toBe('USER_NOT_FOUND');
});

test('RN-IAM-013: the logged user sees their kind, profile and clinic', function (): void {
    $view = InTenant::run($this->account['clinic'], fn () => app(GetCurrentUser::class)->handle($this->account['user']));

    expect(get_object_vars($view))->toBe([
        'id' => $this->account['user']->value,
        'name' => 'Maria Teles',
        'email' => IdentityInput::TITULAR_EMAIL,
        'kind' => 'professional',
        'titular' => true,
        'agendaColor' => 'blue',
        'croNumber' => '12345',
        'croState' => 'SP',
        'clinicId' => $this->account['clinic']->value,
        'clinicName' => 'Clínica Sorriso',
        'timeZone' => 'America/Sao_Paulo',
    ]);
});
