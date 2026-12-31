<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Application\PasswordReset\InspectPasswordReset;
use OdontoApp\IdentityAccess\Application\PasswordReset\PasswordResetLinks;
use OdontoApp\IdentityAccess\Application\PasswordReset\RequestPasswordReset;
use OdontoApp\IdentityAccess\Application\PasswordReset\ResetPassword;
use OdontoApp\IdentityAccess\Application\Port\PasswordResetMailer;
use OdontoApp\IdentityAccess\Application\RemoveUser\RemoveUser;
use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\IdentityAccess\Domain\PasswordReset;
use OdontoApp\IdentityAccess\Domain\ValueObject\PasswordResetToken;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresPasswordResetLocator;
use OdontoApp\IdentityAccess\Infrastructure\Persistence\PostgresPasswordResetRepository;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ForgotPasswordController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\InspectPasswordResetController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\ResetPasswordController;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Interfaces\Http\ProblemDetails;
use Tests\Support\IdentityAccess\FixedAccountStatus;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\RecordingPasswordResetMailer;
use Tests\Support\Mail\BrokenMailServer;
use Tests\Support\Tenancy\InTenant;

/*
 * "Esqueci minha senha" over HTTP (RN-IAM-035, D-056): the same answer for any
 * e-mail, a link that lasts 60 minutes and works once, limits per e-mail + IP
 * and per IP, and a new password that ends the old sessions.
 */

mutates(
    PasswordReset::class,
    PasswordResetToken::class,
    RequestPasswordReset::class,
    InspectPasswordReset::class,
    ResetPassword::class,
    PasswordResetLinks::class,
    PostgresPasswordResetRepository::class,
    PostgresPasswordResetLocator::class,
    ForgotPasswordController::class,
    InspectPasswordResetController::class,
    ResetPasswordController::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-15 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->resets = RecordingPasswordResetMailer::install();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->titular = $this->account['user'];

    $this->forgot = fn (string $email = IdentityInput::TITULAR_EMAIL): TestResponse => $this->postJson('/api/v1/auth/password/forgot', ['email' => $email]);
    $this->inspect = fn (string $token): TestResponse => $this->postJson('/api/v1/auth/password/inspect', ['token' => $token]);
    $this->reset = fn (string $token, string $password = IdentityInput::NEW_PASSWORD): TestResponse => $this->postJson('/api/v1/auth/password/reset', [
        'token' => $token, 'password' => $password, 'password_confirmation' => $password,
    ]);
    $this->hash = fn (): string => InTenant::run($this->clinic, fn (): string => (string) DB::table('identity.users')->where('user_id', $this->titular->value)->value('password_hash'));
    $this->audit = fn (string $action): array => InTenant::run($this->clinic, fn (): array => DB::table('shared.audit_log')->where('action', $action)->get()->all());
});

test('RN-IAM-035: a known e-mail answers 202 and receives a link valid for 60 minutes', function (): void {
    ($this->forgot)(' Maria.Teles@Sorriso.example ')->assertStatus(202)->assertNoContent(202);

    $letter = $this->resets->last();

    expect($this->resets->letters)->toHaveCount(1)
        ->and($letter->email)->toBe(IdentityInput::TITULAR_EMAIL)
        ->and($letter->name)->toBe('Maria Teles')
        ->and($letter->clinicName)->toBe('Clínica Sorriso')
        ->and(strlen($letter->token))->toBe(43)
        ->and($letter->expiresAt->format(DATE_ATOM))->toBe('2026-12-15T10:00:00-03:00')
        ->and(($this->audit)('identity.password_reset_requested'))->toHaveCount(1);
});

test('RN-IAM-035: an unknown or malformed e-mail gets the same 202 and no e-mail goes out', function (): void {
    ($this->forgot)('ninguem@sorriso.example')->assertStatus(202)->assertNoContent(202);
    ($this->forgot)('não é e-mail')->assertStatus(202)->assertNoContent(202);

    expect($this->resets->letters)->toBe([]);
});

test('RN-NOT-006: with the mail server down, a known e-mail gets the same 202 as an unknown one', function (): void {
    $this->app->forgetInstance(PasswordResetMailer::class);
    $server = BrokenMailServer::install();

    ($this->forgot)()->assertStatus(202)->assertNoContent(202);
    expect($server->attempts)->toBe(1);

    ($this->forgot)('ninguem@sorriso.example')->assertStatus(202)->assertNoContent(202);
    expect($server->attempts)->toBe(1);
});

test('RN-IAM-035: an empty e-mail answers 422 with the field', function (): void {
    ($this->forgot)('')->assertStatus(422)->assertJsonPath('violations.0.field', 'email');
});

test('RN-IAM-035: only the token hash is stored, never the token', function (): void {
    ($this->forgot)()->assertStatus(202);
    $token = $this->resets->last()->token;

    $row = InTenant::run($this->clinic, fn () => DB::table('identity.password_resets')->first());

    expect($row->token_hash)->toBe(hash('sha256', $token))
        ->and(json_encode($row))->not->toContain($token);
});

test('RN-IAM-035: the link greets the user by first name and sets the new password; login works with it', function (): void {
    ($this->forgot)()->assertStatus(202);
    $token = $this->resets->last()->token;
    $before = ($this->hash)();

    ($this->inspect)($token)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson(['data' => ['name' => 'Maria']]);
    ($this->reset)($token)->assertNoContent();

    expect(($this->hash)())->not->toBe($before)
        ->and(($this->audit)('identity.password_reset'))->toHaveCount(1);

    $this->postJson('/api/v1/auth/login', ['email' => IdentityInput::TITULAR_EMAIL, 'password' => IdentityInput::NEW_PASSWORD])->assertNoContent();
});

test('RN-IAM-035: the link works once', function (): void {
    ($this->forgot)()->assertStatus(202);
    $token = $this->resets->last()->token;
    ($this->reset)($token)->assertNoContent();

    ($this->reset)($token, 'Outra#Senha2028')
        ->assertStatus(422)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('code', 'PASSWORD_RESET_INVALID');
    ($this->inspect)($token)->assertStatus(422)->assertJsonPath('code', 'PASSWORD_RESET_INVALID');
});

test('RN-IAM-035: the link no longer works after 60 minutes', function (): void {
    ($this->forgot)()->assertStatus(202);
    $token = $this->resets->last()->token;

    $this->clock->advance('PT59M59S');
    ($this->inspect)($token)->assertOk();

    $this->clock->advance('PT1S');
    ($this->inspect)($token)->assertStatus(422)->assertJsonPath('code', 'PASSWORD_RESET_INVALID');
    ($this->reset)($token)->assertStatus(422)->assertJsonPath('code', 'PASSWORD_RESET_INVALID');
});

test('RN-IAM-035: a new request replaces the open link', function (): void {
    ($this->forgot)()->assertStatus(202);
    $first = $this->resets->last()->token;
    ($this->forgot)()->assertStatus(202);
    $second = $this->resets->last()->token;

    ($this->inspect)($first)->assertStatus(422)->assertJsonPath('code', 'PASSWORD_RESET_INVALID');
    ($this->reset)($second)->assertNoContent();
});

test('RN-IAM-035: an unknown or malformed token answers 404 PASSWORD_RESET_NOT_FOUND', function (string $token): void {
    ($this->inspect)($token)->assertNotFound()->assertJsonPath('code', 'PASSWORD_RESET_NOT_FOUND');
    ($this->reset)($token)->assertNotFound()->assertJsonPath('code', 'PASSWORD_RESET_NOT_FOUND');
})->with([
    'unknown' => [str_repeat('a', 43)],
    'malformed' => ['curto'],
]);

test('RN-IAM-035: a weak password is refused and the link stays usable', function (): void {
    ($this->forgot)()->assertStatus(202);
    $token = $this->resets->last()->token;

    ($this->reset)($token, '123')->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');
    ($this->reset)($token)->assertNoContent();
});

test('RN-IAM-035: requests are limited per e-mail + IP; the sixth in a minute answers 429 with Retry-After', function (): void {
    foreach (range(1, 5) as $_) {
        ($this->forgot)()->assertStatus(202);
    }

    ($this->forgot)()
        ->assertStatus(429)
        ->assertHeader('Retry-After', '60')
        ->assertJsonPath('code', 'TOO_MANY_REQUESTS');

    expect($this->resets->letters)->toHaveCount(5);
});

test('RN-IAM-035: requests are limited per IP, whatever the e-mail', function (): void {
    foreach (range(1, 5) as $i) {
        ($this->forgot)("pessoa{$i}@sorriso.example")->assertStatus(202);
    }

    ($this->forgot)()->assertStatus(429);
    expect($this->resets->letters)->toBe([]);

    $this->clock->advance('PT1M');
    ($this->forgot)()->assertStatus(202);
    expect($this->resets->letters)->toHaveCount(1);
});

test('RN-IAM-035: the limit of one IP does not stop the same e-mail at another IP', function (): void {
    $from = fn (string $ip): TestResponse => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/v1/auth/password/forgot', ['email' => IdentityInput::TITULAR_EMAIL]);

    foreach (range(1, 5) as $_) {
        $from('198.51.100.7')->assertStatus(202);
    }

    $from('198.51.100.7')->assertStatus(429);
    $from('198.51.100.8')->assertStatus(202);
    expect($this->resets->letters)->toHaveCount(6);
});

test('RN-IAM-035: an account that is not active still gets the link; login stays blocked', function (): void {
    FixedAccountStatus::bind(AccountStatus::Suspended);

    ($this->forgot)()->assertStatus(202);
    ($this->reset)($this->resets->last()->token)->assertNoContent();

    $this->postJson('/api/v1/auth/login', ['email' => IdentityInput::TITULAR_EMAIL, 'password' => IdentityInput::NEW_PASSWORD])
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_NOT_ACTIVE');
});

test('RN-IAM-036: a removed user gets no link, and a link issued before the removal stops working', function (): void {
    $collaborator = IdentityInput::collaboratorOf($this->clinic, $this->titular);
    ($this->forgot)('joana.recepcao@sorriso.example')->assertStatus(202);
    $token = $this->resets->last()->token;

    $actor = IdentityInput::actor($this->clinic, $this->titular);
    InTenant::run($this->clinic, fn () => app(RemoveUser::class)->handle($actor, $collaborator));

    ($this->inspect)($token)->assertStatus(422)->assertJsonPath('code', 'PASSWORD_RESET_INVALID');

    ($this->forgot)('joana.recepcao@sorriso.example')->assertStatus(202);
    expect($this->resets->letters)->toHaveCount(1);
});
