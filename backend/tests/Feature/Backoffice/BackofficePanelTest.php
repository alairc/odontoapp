<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OdontoApp\Backoffice\Application\Operators\DeactivateOperator;
use OdontoApp\Backoffice\Domain\ValueObject\TotpSecret;
use OdontoApp\Backoffice\Infrastructure\Auth\LaravelOperatorSession;
use OdontoApp\Backoffice\Infrastructure\Auth\OperatorUserProvider;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ShowsDomainErrors;
use OdontoApp\Backoffice\Interfaces\Filament\LoginSteps;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\ChangeProvisionalPasswordPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\EnrollAuthenticatorPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Home;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\OperatorLogin;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\SecondFactorChallenge;
use OdontoApp\Backoffice\Interfaces\Http\Controllers\OperatorLogoutController;
use OdontoApp\Backoffice\Interfaces\Http\Middleware\RenewBackofficeSession;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\BackofficeHttp;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;

/*
 * The screens of the backoffice (ADR-0016 §3 to §6), with the real session:
 * Livewire::test for the forms, HTTP for the panel behind the login.
 */

mutates(
    LaravelOperatorSession::class,
    OperatorUserProvider::class,
    OperatorLogin::class,
    ChangeProvisionalPasswordPage::class,
    EnrollAuthenticatorPage::class,
    SecondFactorChallenge::class,
    Home::class,
    LoginSteps::class,
    ShowsDomainErrors::class,
    RenewBackofficeSession::class,
    OperatorLogoutController::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock(Operators::NOW, 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));

    $this->home = fn (string $session) => $this->withCookie(BackofficeHttp::COOKIE, $session)->get(BackofficeHttp::URL.'/');
    $this->signIn = function (): array {
        $enrolled = BackofficeFlow::enrolled();
        $enrolled['session'] = BackofficeHttp::handOverSession();

        return $enrolled;
    };
});

test('RN-BKO-011: the first access goes through the three screens and shows the recovery codes once', function (): void {
    $provisional = BackofficeFlow::create();

    Livewire::test(OperatorLogin::class)
        ->set('data.email', BackofficeFlow::EMAIL)
        ->set('data.password', $provisional)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect(route(LoginSteps::CHANGE_PASSWORD));

    Livewire::test(ChangeProvisionalPasswordPage::class)
        ->assertSee('troque a senha provisória')
        ->set('data.password', BackofficeFlow::PASSWORD)
        ->set('data.password_confirmation', BackofficeFlow::PASSWORD)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route(LoginSteps::ENROLL));

    $page = Livewire::test(EnrollAuthenticatorPage::class)->assertSee('<svg', false);
    $secret = TotpSecret::fromBase32($page->get('secret'));

    expect($page->get('uri'))->toStartWith('otpauth://totp/');

    $page->set('data.code', BackofficeFlow::code($secret))
        ->call('confirm')
        ->assertHasNoErrors()
        ->assertSee('Guarde os códigos de recuperação');

    $codes = $page->get('recoveryCodes');
    expect($codes)->toHaveCount(10);
    $page->assertSee($codes[0])->assertSee($codes[9]);

    OnBackofficeRole::run(static fn () => Livewire::test(Home::class))->assertSee(BackofficeFlow::NAME)->assertSee('Códigos de recuperação ainda não usados: 10.')
        ->assertDontSee($codes[0]);
});

test('RN-BKO-009: a returning operator types the code, then sees the panel over HTTP', function (): void {
    $secret = BackofficeFlow::enrolled()['secret'];
    BackofficeHttp::handOverSession();
    $this->clock->advance('PT1M');

    Livewire::test(OperatorLogin::class)
        ->set('data.email', BackofficeFlow::EMAIL)
        ->set('data.password', BackofficeFlow::PASSWORD)
        ->call('authenticate')
        ->assertRedirect(route(LoginSteps::SECOND_FACTOR));

    Livewire::test(SecondFactorChallenge::class)
        ->set('data.code', '000000')
        ->call('verify')
        ->assertHasErrors(['data.code'])
        ->set('data.code', BackofficeFlow::code($secret))
        ->call('verify')
        ->assertHasNoErrors()
        ->assertRedirect(Filament::getUrl());

    ($this->home)(BackofficeHttp::handOverSession())->assertOk()->assertSee(BackofficeFlow::NAME)
        ->assertSee('data:image/svg+xml;base64,', false)
        ->assertDontSee('ui-avatars.com', false);
});

test('RN-BKO-005: a wrong password shows the error on the e-mail, the same for any cause', function (string $email, string $password): void {
    BackofficeFlow::enrolled();
    BackofficeHttp::handOverSession();

    Livewire::test(OperatorLogin::class)
        ->set('data.email', $email)
        ->set('data.password', $password)
        ->call('authenticate')
        ->assertHasErrors(['data.email'])
        ->assertSee('E-mail ou senha incorretos.')
        ->assertNoRedirect();
})->with([
    'wrong password' => [BackofficeFlow::EMAIL, 'Errada#Senha2026x'],
    'unknown e-mail' => ['ninguem@odontoapp.example', BackofficeFlow::PASSWORD],
]);

test('CA-BKO-005: a locked operator is told so on the login screen', function (): void {
    BackofficeFlow::enrolled();
    BackofficeHttp::handOverSession();

    for ($i = 0; $i < 5; $i++) {
        Livewire::test(OperatorLogin::class)->set('data.email', BackofficeFlow::EMAIL)->set('data.password', 'Errada#Senha2026x')->call('authenticate');
    }

    Livewire::test(OperatorLogin::class)
        ->set('data.email', BackofficeFlow::EMAIL)
        ->set('data.password', BackofficeFlow::PASSWORD)
        ->call('authenticate')
        ->assertHasErrors(['data.email'])
        ->assertNoRedirect();
});

test('CA-BKO-012: a step screen opened out of order sends to the right one', function (string $page, string $expected): void {
    $provisional = BackofficeFlow::create();

    if ($expected !== 'login') {
        Livewire::test(OperatorLogin::class)->set('data.email', BackofficeFlow::EMAIL)->set('data.password', $provisional)->call('authenticate');
    }

    Livewire::test($page)->assertRedirect($expected === 'login' ? Filament::getLoginUrl() : route($expected));
})->with([
    'code without login' => [SecondFactorChallenge::class, 'login'],
    'password without login' => [ChangeProvisionalPasswordPage::class, 'login'],
    'authenticator without login' => [EnrollAuthenticatorPage::class, 'login'],
    'code before the password' => [SecondFactorChallenge::class, LoginSteps::CHANGE_PASSWORD],
    'authenticator before the password' => [EnrollAuthenticatorPage::class, LoginSteps::CHANGE_PASSWORD],
]);

test('RN-BKO-009: a login in progress expires after 10 minutes', function (): void {
    BackofficeFlow::enrolled();
    BackofficeHttp::handOverSession();

    Livewire::test(OperatorLogin::class)->set('data.email', BackofficeFlow::EMAIL)->set('data.password', BackofficeFlow::PASSWORD)->call('authenticate');

    $this->clock->advance('PT9M59S');
    Livewire::test(SecondFactorChallenge::class)->assertNoRedirect();

    $this->clock->advance('PT1S');
    Livewire::test(SecondFactorChallenge::class)->assertRedirect(Filament::getLoginUrl());
});

test('RN-BKO-001: without a login the panel sends to the login screen', function (): void {
    $this->get(BackofficeHttp::URL.'/')->assertRedirect(Filament::getLoginUrl());
});

test('RN-BKO-007: 30 minutes without a request end the session, audited', function (): void {
    $session = ($this->signIn)()['session'];

    $this->clock->advance('PT29M');
    ($this->home)($session)->assertOk();
    $session = BackofficeHttp::handOverSession();

    $this->clock->advance('PT30M');
    ($this->home)($session)->assertRedirect(Filament::getLoginUrl());

    expect(BackofficeFlow::lastAudit())->toBe(['backoffice.operator_logged_out', 'operator', null])
        ->and(DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'backoffice.operator_logged_out')->value('metadata'))->toBe('{"why": "idle"}');
});

test('RN-BKO-007: the session ends 8 hours after the login', function (): void {
    $session = ($this->signIn)()['session'];

    for ($i = 0; $i < 17; $i++) {
        $this->clock->advance('PT28M');
        ($this->home)($session)->assertOk();
        $session = BackofficeHttp::handOverSession();
    }

    $this->clock->advance('PT4M');
    ($this->home)($session)->assertRedirect(Filament::getLoginUrl());
    expect(DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'backoffice.operator_logged_out')->value('metadata'))->toBe('{"why": "absolute"}');
});

test('RN-BKO-010: "Sair" ends the session through the use case, audited with the IP', function (): void {
    $session = ($this->signIn)()['session'];

    $this->withCookie(BackofficeHttp::COOKIE, $session)->post(BackofficeHttp::URL.'/logout')->assertRedirect(Filament::getLoginUrl());
    $after = BackofficeHttp::handOverSession();

    expect($after)->not->toBe($session)
        ->and(DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'backoffice.operator_logged_out')->value('ip'))->toBe('127.0.0.1');
    ($this->home)($session)->assertRedirect(Filament::getLoginUrl());
});

test('RN-BKO-008: a deactivated operator loses the panel at the next request', function (): void {
    $session = ($this->signIn)()['session'];
    app(DeactivateOperator::class)->handle(BackofficeFlow::EMAIL, 'Saiu da equipe.');

    ($this->home)($session)->assertRedirect(Filament::getLoginUrl());
});

test('RN-BKO-001: the operator session is never read by the app, nor the app session by the backoffice', function (): void {
    $session = ($this->signIn)()['session'];

    $this->withCookie((string) config('session.cookie'), $session)
        ->withHeader('Origin', (string) config('app.url'))
        ->getJson(config('app.url').'/api/v1/me')
        ->assertUnauthorized();

    $this->withCookie((string) config('session.cookie'), $session)->get(BackofficeHttp::URL.'/')->assertRedirect(Filament::getLoginUrl());
});
