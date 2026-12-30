<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Application\LogIn\LogIn;
use OdontoApp\IdentityAccess\Application\Port\LoginThrottle;
use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\IdentityAccess\Domain\ValueObject\LoginAttempts;
use OdontoApp\IdentityAccess\Infrastructure\Auth\IdentityUserProvider;
use OdontoApp\IdentityAccess\Infrastructure\Auth\LaravelSessionAuthenticator;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\LoginController;
use OdontoApp\IdentityAccess\Interfaces\Http\Controllers\MeController;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Interfaces\Http\ProblemDetails;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\Captcha;
use Tests\Support\IdentityAccess\FixedAccountStatus;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\RecordingPasswordResetMailer;

/*
 * The SPA session over HTTP (ADR-0002 §1): Sanctum makes the "api" group
 * stateful for requests from the application's own origin. Every request goes
 * through StartSession with the session cookie of the "browser" chosen, and the
 * guards are forgotten in between, as in two real requests.
 */

mutates(LoginController::class, MeController::class, LaravelSessionAuthenticator::class, IdentityUserProvider::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-12 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->withHeader('Origin', (string) config('app.url'))->withCredentials();

    // Sends the next request as the browser holding this session ID (null: a new browser).
    $this->asBrowser = function (?string $sessionId): void {
        // The Store object outlives a test request; only the handler should remember sessions.
        app('session')->driver()->flush();
        app('auth')->forgetGuards();
        $this->defaultCookies = $sessionId === null ? [] : [(string) config('session.cookie') => $sessionId];
    };
    // Logs in from a new browser; returns its session ID.
    $this->logInBrowser = function (string $password = IdentityInput::PASSWORD): string {
        ($this->asBrowser)(null);
        $this->postJson('/api/v1/auth/login', ['email' => IdentityInput::TITULAR_EMAIL, 'password' => $password])->assertNoContent();

        return app('session')->driver()->getId();
    };
    $this->me = function (string $sessionId): TestResponse {
        ($this->asBrowser)($sessionId);

        return $this->getJson('/api/v1/me');
    };
});

test('RN-IAM-017: logging in opens a session that GET /me reads, with the user and the clinic', function (): void {
    $session = ($this->logInBrowser)();

    ($this->me)($session)->assertOk()
        ->assertExactJson([
            'data' => [
                'id' => $this->account['user']->value,
                'name' => 'Maria Teles',
                'email' => IdentityInput::TITULAR_EMAIL,
                'kind' => 'professional',
                'titular' => true,
                'agenda_color' => 'blue',
                'cro' => ['number' => '12345', 'state' => 'SP'],
                'clinic' => ['id' => $this->account['clinic']->value, 'name' => 'Clínica Sorriso'],
            ],
            'meta' => ['time_zone' => 'America/Sao_Paulo'],
        ]);
});

test('RN-IAM-017: the session ID changes at login (no session fixation)', function (): void {
    ($this->asBrowser)(null);
    $this->getJson('/api/v1/auth/captcha')->assertOk();
    $before = app('session')->driver()->getId();
    $token = app('session')->driver()->token();
    ($this->asBrowser)($before);

    $this->postJson('/api/v1/auth/login', ['email' => IdentityInput::TITULAR_EMAIL, 'password' => IdentityInput::PASSWORD])->assertNoContent();

    // A new session ID and a new CSRF token.
    expect(app('session')->driver()->getId())->not->toBe($before)
        ->and(app('session')->driver()->token())->not->toBe($token);
});

test('RN-IAM-017: logging out ends the session; /me then answers 401', function (): void {
    $session = ($this->logInBrowser)();
    $token = app('session')->driver()->token();
    ($this->asBrowser)($session);

    $this->postJson('/api/v1/auth/logout')->assertNoContent();

    // The session is discarded: new ID and new CSRF token.
    expect(app('session')->driver()->getId())->not->toBe($session)
        ->and(app('session')->driver()->token())->not->toBe($token);
    ($this->me)($session)->assertUnauthorized()
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('code', 'UNAUTHENTICATED');
});

test('RN-IAM-017: logging out without a session is harmless', function (): void {
    ($this->asBrowser)(null);

    $this->postJson('/api/v1/auth/logout')->assertNoContent();
});

test('RN-IAM-017: wrong credentials answer 422 INVALID_CREDENTIALS as problem+json', function (): void {
    ($this->asBrowser)(null);

    $this->postJson('/api/v1/auth/login', ['email' => IdentityInput::TITULAR_EMAIL, 'password' => 'errada'])
        ->assertStatus(422)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('code', 'INVALID_CREDENTIALS')
        ->assertJsonPath('detail', 'E-mail ou senha incorretos.');
});

test('RN-GER-008: a login without e-mail and password lists both fields', function (): void {
    ($this->asBrowser)(null);

    expect($this->postJson('/api/v1/auth/login', ['captcha' => ['challenge' => 'x']])->assertStatus(422)->json('violations.*.field'))
        ->toBe(['email', 'password', 'captcha.solution']);
});

test('RN-IAM-017: a locked login answers 429 TOO_MANY_REQUESTS with Retry-After', function (): void {
    $failures = array_map(fn (int $s) => $this->clock->now()->modify("-{$s} seconds"), [40, 30, 20, 10, 0]);
    app(LoginThrottle::class)->save(LogIn::throttleKey(IdentityInput::TITULAR_EMAIL, '127.0.0.1'), new LoginAttempts($failures));
    ($this->asBrowser)(null);

    $this->postJson('/api/v1/auth/login', ['email' => IdentityInput::TITULAR_EMAIL, 'password' => IdentityInput::PASSWORD])
        ->assertStatus(429)
        ->assertHeader('Retry-After', '20')
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
});

test('D-032: the captcha is required after failures and solved through the API', function (): void {
    config(['identity.captcha.difficulty' => 4]);
    $failures = array_map(fn (int $s) => $this->clock->now()->modify("-{$s} minutes"), [3, 2, 1]);
    app(LoginThrottle::class)->save(LogIn::throttleKey(IdentityInput::TITULAR_EMAIL, '127.0.0.1'), new LoginAttempts($failures));
    ($this->asBrowser)(null);
    $login = ['email' => IdentityInput::TITULAR_EMAIL, 'password' => IdentityInput::PASSWORD];

    $this->postJson('/api/v1/auth/login', $login)
        ->assertStatus(422)
        ->assertJsonPath('code', 'CAPTCHA_REQUIRED')
        ->assertJsonPath('violations.0.field', 'captcha');

    $challenge = $this->getJson('/api/v1/auth/captcha')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.difficulty', 4)
        ->assertJsonPath('data.expires_at', '2026-12-12T12:02:00.000Z')
        ->json('data.challenge');

    $this->postJson('/api/v1/auth/login', [...$login, 'captcha' => ['challenge' => $challenge, 'solution' => Captcha::solve($challenge, 4)]])
        ->assertNoContent();
});

test('RN-IAM-005: an account that is not active answers 403 ACCOUNT_NOT_ACTIVE, without a session', function (): void {
    FixedAccountStatus::bind(AccountStatus::Suspended);
    ($this->asBrowser)(null);

    $this->postJson('/api/v1/auth/login', ['email' => IdentityInput::TITULAR_EMAIL, 'password' => IdentityInput::PASSWORD])
        ->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_NOT_ACTIVE')
        ->assertJsonPath('detail', 'Esta conta está suspensa. Fale com o suporte do OdontoApp.');

    ($this->me)(app('session')->driver()->getId())->assertUnauthorized();
});

test('RN-IAM-018: the session lasts 4 hours of inactivity, renewed by each request', function (): void {
    expect(config('session.lifetime'))->toBe(240)
        ->and(config('session.expire_on_close'))->toBeFalse();

    $session = ($this->logInBrowser)();
    $this->travel(239)->minutes();
    ($this->me)($session)->assertOk();
    $this->travel(239)->minutes();
    ($this->me)($session)->assertOk();
    $this->travel(241)->minutes();

    ($this->me)($session)->assertUnauthorized();
});

test('RN-IAM-018: changing the password keeps the current session and ends the others', function (): void {
    $here = ($this->logInBrowser)();
    $there = ($this->logInBrowser)();
    ($this->asBrowser)($here);

    $this->putJson('/api/v1/me/password', [
        'current_password' => IdentityInput::PASSWORD,
        'password' => IdentityInput::NEW_PASSWORD,
        'password_confirmation' => IdentityInput::NEW_PASSWORD,
    ])->assertNoContent();

    ($this->me)($here)->assertOk();
    ($this->me)($there)->assertUnauthorized();
    expect(($this->logInBrowser)(IdentityInput::NEW_PASSWORD))->toBeString();
});

test('RN-IAM-035: a new password set through the reset link ends every open session', function (): void {
    $resets = RecordingPasswordResetMailer::install();
    $first = ($this->logInBrowser)();
    $second = ($this->logInBrowser)();
    ($this->asBrowser)(null);

    $this->postJson('/api/v1/auth/password/forgot', ['email' => IdentityInput::TITULAR_EMAIL])->assertStatus(202);
    $this->postJson('/api/v1/auth/password/reset', [
        'token' => $resets->last()->token,
        'password' => IdentityInput::NEW_PASSWORD,
        'password_confirmation' => IdentityInput::NEW_PASSWORD,
    ])->assertNoContent();

    ($this->me)($first)->assertUnauthorized();
    ($this->me)($second)->assertUnauthorized();
    expect(($this->logInBrowser)(IdentityInput::NEW_PASSWORD))->toBeString();
});

test('RN-IAM-012: a password change with errors lists all of them', function (): void {
    $session = ($this->logInBrowser)();
    ($this->asBrowser)($session);

    expect($this->putJson('/api/v1/me/password', ['current_password' => 'x', 'password' => 'curta', 'password_confirmation' => 'curta'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->json('violations.*.code'))->toBe(['CURRENT_PASSWORD_INVALID', 'PASSWORD_TOO_SHORT']);
});

test('RN-IAM-010: the invitation link is read and accepted through the API, with the token in the body', function (): void {
    $token = IdentityInput::inviteCollaborator($this->account['clinic'], $this->account['user']);
    ($this->asBrowser)(null);

    $this->postJson('/api/v1/invitations/inspect', ['token' => $token])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['data' => [
            'name' => 'Joana Lima',
            'email' => 'joana.recepcao@sorriso.example',
            'kind' => 'collaborator',
            'titular' => false,
            'clinic_name' => 'Clínica Sorriso',
            'expires_at' => '2026-12-15T12:00:00.000Z',
        ]]);

    $userId = $this->postJson('/api/v1/invitations/accept', ['token' => $token, 'password' => 'Recepcao#2026', 'password_confirmation' => 'Recepcao#2026'])
        ->assertCreated()
        ->json('data.user_id');

    $this->postJson('/api/v1/auth/login', ['email' => 'joana.recepcao@sorriso.example', 'password' => 'Recepcao#2026'])->assertNoContent();
    ($this->me)(app('session')->driver()->getId())->assertOk()->assertJsonPath('data.id', $userId)->assertJsonPath('data.cro', null);
});

test('RN-IAM-010: an unknown link answers 404 INVITATION_NOT_FOUND; a used one 409', function (): void {
    $token = IdentityInput::inviteCollaborator($this->account['clinic'], $this->account['user']);
    IdentityInput::accept($token, 'Recepcao#2026');
    ($this->asBrowser)(null);

    $this->postJson('/api/v1/invitations/inspect', ['token' => str_repeat('A', 43)])
        ->assertNotFound()
        ->assertJsonPath('code', 'INVITATION_NOT_FOUND');
    $this->postJson('/api/v1/invitations/accept', ['token' => $token, 'password' => 'Recepcao#2026', 'password_confirmation' => 'Recepcao#2026'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'INVITATION_ALREADY_USED');
});

test('RN-IAM-001: a session of another clinic sees only its own user in /me', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'dono@outra.example');
    ($this->asBrowser)(null);
    $this->postJson('/api/v1/auth/login', ['email' => 'dono@outra.example', 'password' => IdentityInput::PASSWORD])->assertNoContent();

    ($this->me)(app('session')->driver()->getId())->assertOk()
        ->assertJsonPath('data.id', $other['user']->value)
        ->assertJsonPath('data.clinic.id', $other['clinic']->value);
});

test('RN-IAM-010: no one creates their own user: the only writes without login are the login, the logout, the password reset link (RN-IAM-035), the invitation link (CA-IAM-007), the patient anamnesis link (RN-PRO-016) and the request of the site, which creates no user (RN-ASS-020)', function (): void {
    $open = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RouteDefinition $route): bool => str_starts_with($route->uri(), 'api/')
            && array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) !== []
            && ! in_array('auth', $route->gatherMiddleware(), true))
        ->map(fn (RouteDefinition $route): string => $route->uri())
        ->sort()
        ->values()
        ->all();

    expect($open)->toBe([
        'api/v1/anamnesis-link/inspect',
        'api/v1/anamnesis-link/submit',
        'api/v1/auth/login',
        'api/v1/auth/logout',
        'api/v1/auth/password/forgot',
        'api/v1/auth/password/inspect',
        'api/v1/auth/password/reset',
        'api/v1/invitations/accept',
        'api/v1/invitations/inspect',
        'api/v1/public/signups',
        'api/v1/public/signups/{signup}/confirmation',
        'api/v1/public/signups/{signup}/confirmation-email',
    ]);
});
