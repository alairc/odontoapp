<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Testing\TestResponse;
use OdontoApp\ClinicalRecords\Application\Anamnesis\AnamnesisLinks;
use OdontoApp\IdentityAccess\Application\AccountAccess\CheckAccountAccess;
use OdontoApp\IdentityAccess\Application\Port\AccountSituation;
use OdontoApp\IdentityAccess\Domain\AccountStatus;
use OdontoApp\IdentityAccess\Infrastructure\Account\SubscriptionAccountStatus;
use OdontoApp\IdentityAccess\Infrastructure\Auth\LaravelSessionAuthenticator;
use OdontoApp\IdentityAccess\Interfaces\Http\Middleware\EnsureAccountAccess;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Interfaces\Http\ProblemDetails;
use OdontoApp\Subscriptions\Application\ShowSubscriptionStatus\ShowSubscriptionStatus;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Infrastructure\Accounts\StandingAccountAccess;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\SubscriptionStatusController;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Subscriptions\SituationInput;

/*
 * The situation of the account over HTTP (ADR-0013 §5): the block of the
 * delinquent account, the end of the sessions of the suspended one and what the
 * delinquency screen reads. The first invoice of the clinic is due on
 * 06/05/2027: 16/05 is the last day of the grace, 17/05 the first of the block.
 */

mutates(
    EnsureAccountAccess::class, CheckAccountAccess::class, AccountSituation::class, AccountStatus::class,
    SubscriptionAccountStatus::class, LaravelSessionAuthenticator::class, StandingAccountAccess::class,
    ShowSubscriptionStatus::class, SubscriptionStatusController::class, AnamnesisLinks::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-05-01 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->invoice = InvoiceInput::billedToday($this->clinic);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->delinquent = fn () => $this->clock->setTo('2027-05-17 09:00:00');
    $this->blocked = static fn (TestResponse $response): TestResponse => $response->assertStatus(402)
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('code', 'ACCOUNT_DELINQUENT');

    // Every route behind the login, with made-up parameters: "METHOD uri" => [method, URL].
    $this->routes = static function (): array {
        $found = [];
        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with($route->uri(), 'api/') || ! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            $parameters = array_fill_keys($route->parameterNames(), '01936a00-0000-7000-8000-0000000000ff');
            $method = array_values(array_diff($route->methods(), ['HEAD']))[0];
            $found["{$method} {$route->uri()}"] = [$method, app(UrlGenerator::class)->toRoute($route, $parameters, false)];
        }

        return $found;
    };

    // Real sessions, as in SessionLoginTest: the browser holding this session ID (null: a new one).
    $this->asBrowser = function (?string $sessionId): void {
        $this->withHeader('Origin', (string) config('app.url'))->withCredentials();
        app('session')->driver()->flush();
        app('auth')->forgetGuards();
        $this->defaultCookies = $sessionId === null ? [] : [(string) config('session.cookie') => $sessionId];
    };
    $this->logIn = function (): TestResponse {
        ($this->asBrowser)(null);

        return $this->postJson('/api/v1/auth/login', ['email' => IdentityInput::TITULAR_EMAIL, 'password' => IdentityInput::PASSWORD]);
    };
    $this->session = function (): string {
        ($this->logIn)()->assertNoContent();

        return app('session')->driver()->getId();
    };
    $this->me = function (string $session): TestResponse {
        ($this->asBrowser)($session);

        return $this->getJson('/api/v1/me');
    };
});

test('RN-ASS-062: a delinquent account answers 402 on every business endpoint; only the closed list stays open', function (): void {
    ($this->delinquent)();
    $open = [];

    foreach (($this->routes)() as $key => [$method, $url]) {
        ($this->as)($this->maria);
        $response = $this->json($method, $url);

        if ($response->getStatusCode() !== 402) {
            $open[] = $key;
        } else {
            ($this->blocked)($response);
        }
    }

    expect($open)->toEqualCanonicalizing([
        'GET api/v1/me',
        'GET api/v1/me/permissions',
        'GET api/v1/subscription/status',
        'GET api/v1/subscription/invoices',
        'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/link',
        'GET api/v1/subscription/invoices/{invoice}/fiscal-note/{kind}/content',
    ])->and(count(($this->routes)()))->toBeGreaterThan(100);
});

test('RN-BKO-023: a suspended account answers 403 ACCOUNT_NOT_ACTIVE on every endpoint behind the login', function (): void {
    SituationInput::suspend($this->clinic);

    foreach (($this->routes)() as $key => [$method, $url]) {
        ($this->as)($this->maria);
        $response = $this->json($method, $url);

        expect([$key, $response->getStatusCode(), $response->json('code')])->toBe([$key, 403, 'ACCOUNT_NOT_ACTIVE']);
    }
});

test('RN-ASS-061: the 10th day after the due date is still free and the 11th is blocked, for every user (CA-ASS-003)', function (): void {
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    foreach ([$this->maria, $joana] as $user) {
        $this->clock->setTo('2027-05-16 23:59:59');
        ($this->as)($user);
        $this->getJson('/api/v1/patients')->assertOk();

        $this->clock->setTo('2027-05-17 00:00:00');
        ($this->as)($user);
        ($this->blocked)($this->getJson('/api/v1/patients'));
        $this->call('HEAD', '/api/v1/patients', server: ['HTTP_ACCEPT' => 'application/json'])->assertStatus(402);
        $this->call('HEAD', '/api/v1/me')->assertOk();
    }
});

test('RN-ASS-065: the payment frees the access on the next request; its reversal blocks it again', function (): void {
    ($this->delinquent)();
    ($this->as)($this->maria);
    ($this->blocked)($this->getJson('/api/v1/patients'));

    InvoiceInput::pay($this->invoice, '2027-05-17');
    ($this->as)($this->maria);
    $this->getJson('/api/v1/patients')->assertOk();

    InvoiceInput::manage(fn (AccountInvoices $invoices) => $invoices->reversePayment($this->clinic, $this->invoice->invoiceId, 'Pagamento de outra conta'));
    ($this->as)($this->maria);
    ($this->blocked)($this->getJson('/api/v1/patients'));
});

test('ADR-0004: the situation of an account does not touch another', function (): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'ana.maria@consultorio.example');
    ($this->delinquent)();

    ($this->as)($other['user']);
    $this->getJson('/api/v1/patients')->assertOk();
    SituationInput::suspend($this->clinic);
    ($this->as)($other['user']);
    $this->getJson('/api/v1/patients')->assertOk();
});

test('RN-BKO-023: suspending ends the open session on the next request, and nobody logs in (CA-BKO-006)', function (): void {
    $session = ($this->session)();
    ($this->me)($session)->assertOk();
    $this->clock->advance('PT1M');
    SituationInput::suspend($this->clinic);

    ($this->me)($session)->assertForbidden()
        ->assertJsonPath('code', 'ACCOUNT_NOT_ACTIVE')
        ->assertJsonPath('reasons.0.code', 'ACCOUNT_STATUS')
        ->assertJsonPath('reasons.0.status', 'suspended');
    ($this->me)($session)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    ($this->logIn)()->assertForbidden()->assertJsonPath('code', 'ACCOUNT_NOT_ACTIVE');

    $this->clock->advance('PT1M');
    SituationInput::reactivate($this->clinic);
    ($this->me)(($this->session)())->assertOk();
});

test('RN-BKO-023: a session older than the suspension ends even when the account was reactivated before its next request', function (): void {
    $session = ($this->session)();
    $this->clock->advance('PT1M');
    SituationInput::suspend($this->clinic);
    $this->clock->advance('PT1M');
    SituationInput::reactivate($this->clinic);

    ($this->me)($session)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    // The session is discarded, not only refused.
    expect(app('session')->driver()->getId())->not->toBe($session);
    ($this->me)($session)->assertUnauthorized();
    ($this->me)(($this->session)())->assertOk();
});

test('RN-ASS-062: a delinquent account logs in to reach the delinquency screen, and logs out', function (): void {
    ($this->delinquent)();
    $session = ($this->session)();

    ($this->me)($session)->assertOk();
    ($this->asBrowser)($session);
    ($this->blocked)($this->getJson('/api/v1/patients'));
    ($this->asBrowser)($session);
    $this->postJson('/api/v1/auth/logout')->assertNoContent();
});

test('RN-ASS-063: only the titular and who has reports.financial see the overdue invoice and how to pay', function (): void {
    config(['platform.support_email' => 'suporte@odontoapp.example']);
    InvoiceInput::manage(static fn (AccountInvoices $invoices) => $invoices->updatePaymentInstructions('Pix: financeiro@odontoapp.example'));
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $allow = function (Uuid $user, string ...$permissions): void {
        ($this->as)($this->maria)->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $permissions])->assertSuccessful();
    };
    $allow($joana);
    $allow($rui);
    ($this->delinquent)();
    $status = function (Uuid $user): array {
        ($this->as)($user);

        return $this->getJson('/api/v1/subscription/status')->assertOk()->json('data');
    };

    $complete = [
        'status' => 'delinquent',
        'trial' => null,
        'overdue' => ['due_on' => '2027-05-06', 'days_overdue' => 11, 'regularize_by' => '2027-05-16'],
        'sees_invoices' => true,
        'payment_instructions' => 'Pix: financeiro@odontoapp.example',
        'support_email' => 'suporte@odontoapp.example',
    ];
    $reduced = [...$complete, 'overdue' => null, 'sees_invoices' => false, 'payment_instructions' => null];

    expect($status($this->maria))->toBe($complete)
        ->and($status($joana))->toBe($reduced)
        ->and($status($rui))->toBe($reduced);

    ($this->as)($joana);
    $this->getJson('/api/v1/subscription/invoices')->assertForbidden();

    $this->clock->setTo('2027-05-16 09:00:00');
    $allow($joana, 'reports.financial');
    ($this->delinquent)();
    expect($status($joana))->toBe($complete);
});

test('RN-ASS-060: in the grace the titular is told until when to pay; paid, nothing is overdue', function (): void {
    $this->clock->setTo('2027-05-07 09:00:00');
    ($this->as)($this->maria);
    $this->getJson('/api/v1/subscription/status')->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.overdue', ['due_on' => '2027-05-06', 'days_overdue' => 1, 'regularize_by' => '2027-05-16']);

    InvoiceInput::pay($this->invoice, '2027-05-07');
    ($this->as)($this->maria);
    $this->getJson('/api/v1/subscription/status')->assertOk()
        ->assertJsonPath('data.overdue', null)
        ->assertJsonPath('data.payment_instructions', null);
});

test('RN-ASS-042: only the titular sees the days left of the trial, until its last day', function (): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'ana.maria@consultorio.example');
    $joana = IdentityInput::collaboratorOf($other['clinic'], $other['user']);
    PlanInput::hire($other['clinic']);
    $trial = function (Uuid $user, string $status = 'trial'): ?array {
        ($this->as)($user);

        return $this->getJson('/api/v1/subscription/status')->assertOk()->assertJsonPath('data.status', $status)->json('data.trial');
    };

    $this->clock->setTo('2027-06-20 09:00:00');
    expect($trial($other['user']))->toBe(['ends_on' => '2027-06-30', 'days_left' => 10])
        ->and($trial($joana))->toBeNull();
    $this->clock->setTo('2027-07-01 09:00:00');
    expect($trial($other['user'], 'active'))->toBeNull();
});

test('RN-ASS-064: the anamnesis link works with the account delinquent and stops with it suspended', function (): void {
    $patient = AppointmentInput::patient($this->clinic, 'Mariana Lopes');
    $this->clock->setTo('2027-05-16 20:00:00');
    ($this->as)($this->maria);
    $token = substr((string) $this->postJson("/api/v1/patients/{$patient->value}/anamnesis-links")->assertCreated()->json('data.url'), -43);
    ($this->delinquent)();
    $inspect = function () use ($token): TestResponse {
        app('auth')->forgetGuards();

        return $this->postJson('/api/v1/anamnesis-link/inspect', ['token' => $token]);
    };

    $inspect()->assertOk();
    SituationInput::suspend($this->clinic);
    $inspect()->assertNotFound()->assertJsonPath('code', 'ANAMNESIS_LINK_EXPIRED');
    SituationInput::reactivate($this->clinic);
    $inspect()->assertOk();
    $this->postJson('/api/v1/anamnesis-link/submit', ['token' => $token, 'answers' => ['smoker' => 'no'], 'declared' => true])->assertSuccessful();
});
