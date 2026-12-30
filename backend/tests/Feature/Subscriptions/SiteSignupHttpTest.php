<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Clinics\Infrastructure\Accounts\PostgresAccountRegistration;
use OdontoApp\IdentityAccess\Application\Captcha\CaptchaGate;
use OdontoApp\IdentityAccess\Infrastructure\Accounts\RegisteredLoginEmails;
use OdontoApp\Notifications\Infrastructure\Persistence\PostgresPlatformEmailNotices;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ConfirmSignup\ConfirmSignup;
use OdontoApp\Subscriptions\Application\RequestSignup\LegalTexts;
use OdontoApp\Subscriptions\Application\RequestSignup\RequestSignup;
use OdontoApp\Subscriptions\Application\RequestSignup\SignupAvailability;
use OdontoApp\Subscriptions\Application\RequestSignup\SignupClinicInput;
use OdontoApp\Subscriptions\Application\ResendSignupLink\ResendSignupLink;
use OdontoApp\Subscriptions\Application\ShowSitePlans\ShowSitePlans;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSignupRepository;
use OdontoApp\Subscriptions\Infrastructure\Signup\SiteSignupMailer;
use OdontoApp\Subscriptions\Interfaces\Http\Requests\SignupRequest;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Mail\BrokenMailServer;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Subscriptions\SignupInput;

/* The sign-up of the site, on the role of the application (RN-ASS-003, RN-ASS-020 to RN-ASS-029). */

mutates(
    RequestSignup::class, SignupClinicInput::class, SignupAvailability::class, LegalTexts::class, ConfirmSignup::class, ResendSignupLink::class,
    ShowSitePlans::class, PostgresSignupRepository::class, SiteSignupMailer::class, SignupRequest::class,
    PostgresAccountRegistration::class, RegisteredLoginEmails::class, CaptchaGate::class, PostgresPlatformEmailNotices::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-03-01 10:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    $this->server = BrokenMailServer::install();
    $this->server->down = false;
    $this->plan = PlanInput::create();
    $this->post = fn (array $overrides = []) => $this->postJson('/api/v1/public/signups', [...SignupInput::body($this->plan, $overrides), 'captcha' => SignupInput::captcha()]);
    $this->confirm = fn (string $signup, ?string $token = null) => $this->postJson('/api/v1/public/signups/confirmation', ['signup_id' => $signup, 'token' => $token ?? SignupInput::token($this->server)]);
    $this->stored = static fn (): array => DB::connection('pgsql_backoffice')->table('subscriptions.signups')->orderBy('requested_at')->orderByRaw('ctid')->get()->all();
    $this->violations = static fn ($response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
});

test('RN-ASS-003: the site shows the active and visible plans, the cheapest first, with the legal texts in force', function (): void {
    $cheap = PlanInput::create(['name' => 'Inicial', 'priceCents' => 9990, 'maxExamStorageGb' => null]);
    PlanInput::create(['name' => 'Sob medida', 'visibleOnSite' => false]);
    $off = PlanInput::create(['name' => 'Antigo']);
    PlanInput::manage(static fn (SubscriptionPlans $plans) => $plans->changeAvailability($off, false));
    config(['platform.support_email' => 'suporte@odontoapp.example']);

    $this->getJson('/api/v1/public/plans')->assertOk()->assertExactJson([
        'data' => [
            ['plan_id' => $cheap->value, 'name' => 'Inicial', 'description' => 'Para consultórios com até dois dentistas.', 'price_cents' => 9990, 'billing_period' => 'monthly', 'max_professionals' => 2, 'max_users' => 5, 'max_exam_storage_gb' => null],
            ['plan_id' => $this->plan->value, 'name' => 'Essencial', 'description' => 'Para consultórios com até dois dentistas.', 'price_cents' => 19990, 'billing_period' => 'monthly', 'max_professionals' => 2, 'max_users' => 5, 'max_exam_storage_gb' => 20],
        ],
        'meta' => ['terms_version' => config('site.terms_version'), 'privacy_version' => config('site.privacy_version'), 'support_email' => 'suporte@odontoapp.example'],
    ]);
});

test('RN-ASS-020: a sign-up is a request: no clinic, no user, and a link to confirm the e-mail', function (): void {
    $response = ($this->post)()->assertCreated();
    $signup = $response->json('data.signup_id');
    $response->assertExactJson(['data' => ['signup_id' => $signup, 'email' => SignupInput::EMAIL, 'emailed' => true]]);

    $row = ($this->stored)()[0];
    expect($row)->toMatchObject([
        'signup_id' => $signup, 'plan_id' => $this->plan->value, 'status' => 'unconfirmed', 'document' => '11222333000181',
        'titular_name' => 'Maria Teles', 'titular_email' => SignupInput::EMAIL, 'titular_mobile' => '11987654321',
        'terms_version' => config('site.terms_version'), 'privacy_version' => config('site.privacy_version'), 'terms_accepted_ip' => '127.0.0.1', 'confirmed_at' => null,
    ])->and(json_decode($row->clinic, true))->toEqual([
        'contractorType' => 'company', 'legalName' => 'Clínica Sorriso Vivo Ltda.', 'document' => '11222333000181', 'municipalRegistration' => '1.234.567-8',
        'tradeName' => 'Clínica Sorriso Vivo', 'commercialPhone' => '1134567890', 'invoiceEmail' => SignupInput::EMAIL, 'timeZone' => 'America/Sao_Paulo',
        'fiscalAddress' => ClinicInput::address(['cep' => '01310100']), 'commercialAddress' => ClinicInput::address(['cep' => '01310100', 'number' => '200']),
    ])->and($row->clinic)->toContain('Clínica')
        ->and(DB::connection('pgsql_backoffice')->table('clinics.backoffice_accounts')->count())->toBe(0);

    $mail = $this->server->taken[0];
    $token = SignupInput::token($this->server);
    expect($mail->getTo()[0]->getAddress())->toBe(SignupInput::EMAIL)
        ->and($mail->getSubject())->toBe('Confirme o seu e-mail para concluir o cadastro no OdontoApp')
        ->and($mail->getTextBody())->toContain('Olá, Maria Teles.')->toContain('Clínica Sorriso Vivo')->toContain('24 horas')
        ->toContain(rtrim((string) config('site.url'), '/')."/cadastro/confirmar#{$signup}.{$token}")
        ->and($row->link_token_hash)->toBe(hash('sha256', $token));
});

test('RN-ASS-029: the time zone comes from the state of the commercial address; an invoice e-mail typed is kept', function (): void {
    ($this->post)(['commercial_address' => ClinicInput::address(['state' => 'AM']), 'invoice_email' => 'nota@sorrisovivo.example'])->assertCreated();

    expect(json_decode(($this->stored)()[0]->clinic, true))->toMatchArray(['timeZone' => 'America/Manaus', 'invoiceEmail' => 'nota@sorrisovivo.example']);
});

test('RN-ASS-021: the link puts the request in analysis and the titular is told (RN-ASS-024)', function (): void {
    $signup = ($this->post)()->json('data.signup_id');
    ($this->confirm)($signup)->assertNoContent();

    expect(($this->stored)()[0]->status)->toBe('pending');
    $notice = DB::connection('pgsql_system')->table('notifications.platform_email_notices')->sole();
    expect($notice)->toMatchObject(['type' => 'subscriptions.signup_received', 'recipient_email' => SignupInput::EMAIL, 'subject' => 'Cadastro recebido, em análise'])
        ->and($notice->body)->toContain('Clínica Sorriso Vivo')->toContain('em análise');

    ($this->confirm)($signup)->assertStatus(422)->assertJsonPath('code', 'SIGNUP_LINK_INVALID');
});

test('RN-ASS-021: a wrong, old or unknown link confirms nothing', function (): void {
    $signup = ($this->post)()->json('data.signup_id');
    $first = SignupInput::token($this->server);

    ($this->confirm)($signup, 'errado')->assertStatus(422)->assertJsonPath('code', 'SIGNUP_LINK_INVALID');
    ($this->confirm)('01936c00-0000-7000-8000-00000000dead', $first)->assertStatus(422)->assertJsonPath('code', 'SIGNUP_LINK_INVALID');

    $this->postJson('/api/v1/public/signups/confirmation-email', ['signup_id' => $signup])->assertOk()->assertExactJson(['data' => ['emailed' => true]]);
    ($this->confirm)($signup, $first)->assertStatus(422)->assertJsonPath('code', 'SIGNUP_LINK_INVALID');

    $this->clock->advance('PT24H');
    ($this->confirm)($signup)->assertStatus(422)->assertJsonPath('code', 'SIGNUP_LINK_EXPIRED');
    expect(($this->stored)()[0]->status)->toBe('unconfirmed');
});

test('RN-ASS-021: another link goes only to a request waiting for it, and says when the e-mail did not go out', function (): void {
    $signup = ($this->post)()->json('data.signup_id');
    $this->server->down = true;
    $this->postJson('/api/v1/public/signups/confirmation-email', ['signup_id' => $signup])->assertOk()->assertExactJson(['data' => ['emailed' => false]]);
    $this->postJson('/api/v1/public/signups/confirmation-email', ['signup_id' => '01936c00-0000-7000-8000-00000000dead'])->assertNotFound()->assertJsonPath('code', 'SIGNUP_NOT_FOUND');
});

test('CA-ASS-011: every broken field comes back at once, before the captcha', function (): void {
    $response = $this->postJson('/api/v1/public/signups', SignupInput::body($this->plan, [
        'legal_name' => '', 'trade_name' => '', 'document' => '11.222.333/0001-00', 'municipal_registration' => '', 'commercial_phone' => '', 'commercial_address' => null,
    ]))->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(($this->violations)($response))->toEqualCanonicalizing([
        ['COMPANY_NAME_REQUIRED', 'legal_name'], ['TRADE_NAME_REQUIRED', 'trade_name'], ['CNPJ_INVALID', 'document'],
        ['MUNICIPAL_REGISTRATION_REQUIRED', 'municipal_registration'], ['PHONE_REQUIRED', 'commercial_phone'], ['BUSINESS_ADDRESS_REQUIRED', 'commercial_address'],
    ])->and(($this->stored)())->toBe([]);
});

test('RN-ASS-026: an empty request says what is missing in each part', function (): void {
    $response = $this->postJson('/api/v1/public/signups', ['contractor_type' => 'company'])->assertStatus(422);
    $violations = ($this->violations)($response);

    expect($violations)->toContain(['SUBSCRIPTION_PLAN_REQUIRED', 'plan_id'], ['FISCAL_ADDRESS_REQUIRED', 'fiscal_address'], ['TERMS_NOT_ACCEPTED', 'terms_version'], ['TERMS_NOT_ACCEPTED', 'privacy_version'])
        ->and(array_column($violations, 1))->toContain('titular.name', 'titular.email', 'titular.mobile')->not->toContain('invoice_email');
});

test('RN-ASS-026: a field of the wrong shape or too long is refused in every field at once', function (): void {
    $address = ClinicInput::address();
    $long = str_repeat('a', 301);
    $texts = ['plan_id', 'contractor_type', 'legal_name', 'document', 'municipal_registration', 'trade_name', 'commercial_phone', 'invoice_email', 'terms_version', 'privacy_version'];
    $send = fn (mixed $value) => $this->postJson('/api/v1/public/signups', [
        ...array_fill_keys($texts, $value),
        'fiscal_address' => [...$address, 'cep' => $value], 'commercial_address' => [...$address, 'city' => $value],
        'titular' => ['name' => $value, 'email' => 'a@b.example', 'mobile' => '1'], 'captcha' => ['challenge' => is_string($value) ? str_repeat('a', 501) : $value, 'solution' => '1'],
    ])->assertStatus(422);
    $fields = [...$texts, 'fiscal_address.cep', 'commercial_address.city', 'titular.name', 'captcha.challenge'];

    expect(array_values(array_unique(array_column($send(['lista'])->json('violations'), 'field'))))->toEqualCanonicalizing($fields)
        ->and(array_column(($send($long))->json('violations'), 'code'))->toBe(array_fill(0, 14, 'MAX'));

    $response = $this->postJson('/api/v1/public/signups', ['fiscal_address' => 'texto', 'commercial_address' => 'texto', 'titular' => 'texto', 'captcha' => 'texto'])->assertStatus(422);
    expect(array_column($response->json('violations'), 'field'))->toEqualCanonicalizing(['fiscal_address', 'commercial_address', 'titular', 'captcha']);
});

test('RN-ASS-026: blanks count as empty, and an empty address is a single error', function (): void {
    $blank = array_fill_keys(['cep', 'street', 'number', 'complement', 'district', 'city', 'state'], ' ');
    $response = ($this->post)(['plan_id' => ' ', 'commercial_phone' => '  ', 'invoice_email' => '  ', 'fiscal_address' => $blank, 'commercial_address' => $blank, 'trade_name' => ' '])->assertStatus(422);

    expect(($this->violations)($response))->toEqualCanonicalizing([
        ['SUBSCRIPTION_PLAN_REQUIRED', 'plan_id'], ['PHONE_REQUIRED', 'commercial_phone'], ['TRADE_NAME_REQUIRED', 'trade_name'],
        ['FISCAL_ADDRESS_REQUIRED', 'fiscal_address'], ['BUSINESS_ADDRESS_REQUIRED', 'commercial_address'],
    ]);
});

test('RN-ASS-026: a wrong part of an address, and a wrong invoice e-mail, keep their own error', function (): void {
    $response = ($this->post)(['fiscal_address' => ClinicInput::address(['cep' => '1']), 'invoice_email' => 'sem-arroba'])->assertStatus(422);

    expect(array_column(($this->violations)($response), 1))->toEqualCanonicalizing(['fiscal_address.cep', 'invoice_email']);
});

test('RN-ASS-020: only the texts in force are accepted', function (): void {
    $response = ($this->post)(['terms_version' => 'antiga', 'privacy_version' => 'antiga'])->assertStatus(422);

    expect(($this->violations)($response))->toBe([['TERMS_OUTDATED', 'terms_version'], ['TERMS_OUTDATED', 'privacy_version']]);
});

test('CA-ASS-015: a person signs up with a CPF and no municipal registration; a company needs it (RN-ASS-025a)', function (): void {
    $person = ['contractor_type' => 'individual', 'legal_name' => 'Maria Teles', 'document' => ClinicInput::CPF, 'municipal_registration' => null];

    ($this->post)($person)->assertCreated();
    $response = ($this->post)([...$person, 'contractor_type' => 'company', 'document' => ClinicInput::CNPJ])->assertStatus(422);

    expect(($this->violations)($response))->toBe([['MUNICIPAL_REGISTRATION_REQUIRED', 'municipal_registration']])
        ->and(json_decode(($this->stored)()[0]->clinic, true))->toMatchArray(['contractorType' => 'individual', 'municipalRegistration' => null]);
});

test('RN-ASS-027: the municipal registration is kept as typed', function (): void {
    ($this->post)(['municipal_registration' => '12.345/A-6'])->assertCreated();

    expect(json_decode(($this->stored)()[0]->clinic, true)['municipalRegistration'])->toBe('12.345/A-6');
});

test('CA-ASS-009: a plan off the site is refused with SUBSCRIPTION_PLAN_UNAVAILABLE', function (): void {
    $hidden = PlanInput::create(['name' => 'Sob medida', 'visibleOnSite' => false]);

    foreach ([$hidden->value, '01936c00-0000-7000-8000-00000000dead', 'qualquer'] as $planId) {
        expect(($this->violations)(($this->post)(['plan_id' => $planId])->assertStatus(422)))->toBe([['SUBSCRIPTION_PLAN_UNAVAILABLE', 'plan_id']]);
    }
});

test('CA-ASS-018: a request without a confirmed e-mail holds no document; confirmed, it does', function (): void {
    $first = ($this->post)()->json('data.signup_id');
    $firstToken = SignupInput::token($this->server);
    $second = ($this->post)(['titular' => ['name' => 'Rafael Couto', 'email' => 'rafael.couto@sorrisovivo.example', 'mobile' => '11987654322']])->assertCreated()->json('data.signup_id');

    ($this->confirm)($second)->assertNoContent();
    ($this->confirm)($first, $firstToken)->assertConflict()->assertJsonPath('code', 'SIGNUP_NOT_POSSIBLE');
    ($this->post)()->assertConflict()->assertJsonPath('code', 'SIGNUP_NOT_POSSIBLE');
    expect(array_column(($this->stored)(), 'status'))->toBe(['unconfirmed', 'pending']);
});

test('RN-ASS-022: an account born between the request and the confirmation refuses the link', function (): void {
    $signup = ($this->post)()->json('data.signup_id');
    ClinicInput::register(ClinicInput::company());

    ($this->confirm)($signup)->assertConflict()->assertJsonPath('code', 'SIGNUP_NOT_POSSIBLE');
    expect(($this->stored)()[0]->status)->toBe('unconfirmed');
});

test('CA-ASS-016: a document or an e-mail of an account gets the same generic refusal (RN-ASS-022)', function (): void {
    IdentityInput::mailer();
    IdentityInput::account();
    $refused = static fn ($response): array => [$response->status(), $response->json('code'), $response->json('detail'), $response->json('violations') ?? []];

    $byDocument = $refused(($this->post)());
    $byEmail = $refused(($this->post)(['document' => ClinicInput::OTHER_CNPJ, 'titular' => ['name' => 'Maria Teles', 'email' => strtoupper(IdentityInput::TITULAR_EMAIL), 'mobile' => '11987654321']]));

    expect($byDocument)->toBe([409, 'SIGNUP_NOT_POSSIBLE', 'Não foi possível concluir o cadastro. Fale com o suporte do OdontoApp.', []])
        ->and($byEmail)->toBe($byDocument);

    $clinic = ClinicInput::register(ClinicInput::individual());
    expect($refused(($this->post)(['contractor_type' => 'individual', 'document' => ClinicInput::CPF])))->toBe($byDocument)
        ->and($clinic)->toBeInstanceOf(Uuid::class);
});

test('RN-ASS-023: without a solved captcha there is no sign-up', function (): void {
    $this->postJson('/api/v1/public/signups', SignupInput::body($this->plan))->assertStatus(422)->assertJsonPath('code', 'CAPTCHA_REQUIRED');
    $captcha = SignupInput::captcha();
    $this->postJson('/api/v1/public/signups', [...SignupInput::body($this->plan), 'captcha' => ['challenge' => $captcha['challenge']]])->assertStatus(422)->assertJsonPath('code', 'CAPTCHA_REQUIRED');
    $this->postJson('/api/v1/public/signups', [...SignupInput::body($this->plan), 'captcha' => ['challenge' => $captcha['challenge'], 'solution' => 'x']])->assertStatus(422)->assertJsonPath('code', 'CAPTCHA_INVALID');
    $this->getJson('/api/v1/public/captcha')->assertOk()->assertJsonStructure(['data' => ['challenge', 'difficulty']]);

    expect(($this->stored)())->toBe([]);
});

test('RN-ASS-023: 20 tries an hour by IP, and 5 links an hour by request', function (): void {
    $signup = ($this->post)()->json('data.signup_id');
    foreach (range(1, 19) as $try) {
        $this->postJson('/api/v1/public/signups', [])->assertStatus(422);
    }
    $this->postJson('/api/v1/public/signups', [])->assertStatus(429);

    foreach (range(1, 5) as $try) {
        $this->postJson('/api/v1/public/signups/confirmation-email', ['signup_id' => $signup])->assertOk();
    }
    $this->postJson('/api/v1/public/signups/confirmation-email', ['signup_id' => $signup])->assertStatus(429);
    $this->postJson('/api/v1/public/signups/confirmation-email', ['signup_id' => strtoupper($signup)])->assertStatus(429);
});

test('RN-ASS-024: before the approval, the login of the titular answers like any wrong password (CA-ASS-001, S-07)', function (): void {
    ($this->confirm)(($this->post)()->json('data.signup_id'))->assertNoContent();

    $this->postJson('/api/v1/auth/login', ['email' => SignupInput::EMAIL, 'password' => IdentityInput::PASSWORD])->assertStatus(422)->assertJsonPath('code', 'INVALID_CREDENTIALS');
});

test('RN-ASS-022: the application of the site cannot list nor decide the requests', function (string $sql): void {
    ($this->post)()->assertCreated();

    expect(fn () => DB::connection('pgsql')->transaction(fn () => DB::connection('pgsql')->select($sql)))->toThrow(QueryException::class, 'permission denied');
})->with([
    'read' => 'select titular_email from subscriptions.signups',
    'approve' => 'update subscriptions.signups set account_id = gen_random_uuid()',
    'delete' => 'delete from subscriptions.signups',
    'read the notices' => 'select recipient_email from notifications.platform_email_notices',
    'ask about trials' => 'select trial_document from subscriptions.backoffice_trial_documents',
]);
