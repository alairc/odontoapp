<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OdontoApp\Backoffice\Application\Accounts\AccountOpening;
use OdontoApp\Backoffice\Application\Accounts\ListAccounts;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Application\Signups\ApproveSignup;
use OdontoApp\Backoffice\Application\Signups\GetSignup;
use OdontoApp\Backoffice\Application\Signups\ListSignups;
use OdontoApp\Backoffice\Application\Signups\RejectSignup;
use OdontoApp\Backoffice\Application\Signups\TitularProfile;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups\SignupPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups\SignupsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Signups\SignupView;
use OdontoApp\Clinics\Contracts\Accounts\ClinicAccounts;
use OdontoApp\IdentityAccess\Contracts\Accounts\TitularWelcome;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\DecideSignup\ApproveSignup as DecideApproval;
use OdontoApp\Subscriptions\Application\DecideSignup\RejectSignup as DecideRejection;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresSignups;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Mail\BrokenMailServer;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Subscriptions\SignupInput;

/* The sign-ups of the site in the backoffice (RN-BKO-019, RN-ASS-030 to RN-ASS-034, RN-ASS-041). */

mutates(
    SignupsPage::class, SignupPage::class, SignupView::class, ListSignups::class, GetSignup::class, ApproveSignup::class, RejectSignup::class,
    AccountOpening::class, PostgresSignups::class, DecideApproval::class, DecideRejection::class, SignupRecord::class,
);

const RAFAEL = ['name' => 'Rafael Couto', 'email' => 'rafael.couto@mailinator.com', 'mobile' => '(11) 98765-4322'];

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-03-01 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
    $this->server = BrokenMailServer::install();
    $this->server->down = false;
    $this->invitations = IdentityInput::mailer();
    BackofficeFlow::enrolled();
    $this->plan = PlanInput::create();
    $this->signup = SignupInput::pending($this->server, $this->plan);
    $this->page = fn (?Uuid $signup = null) => Livewire::test(SignupPage::class, ['signupId' => ($signup ?? $this->signup)->value]);
    $this->accounts = static fn (): array => app(ListAccounts::class)->handle('', 1)->items;
    $this->row = fn (?Uuid $signup = null): object => DB::connection('pgsql_backoffice')->table('subscriptions.signups')->where('signup_id', ($signup ?? $this->signup)->value)->sole();
    $this->audit = static fn (): array => array_map(
        static fn (object $row): array => [$row->action, $row->ip, $row->affected_clinic_id, $row->reason, json_decode($row->metadata, true)],
        DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'like', 'backoffice.%')->orderBy('occurred_at')->orderByRaw('ctid')->get()->filter(static fn (object $row): bool => preg_match('/signup|account_|titular/', $row->action) === 1)->values()->all(),
    );
});

test('CA-ASS-001: approved, the account is born with its trial and the titular creates the password by the link and logs in', function (): void {
    OnBackofficeRole::enter();
    expect(($this->accounts)())->toBe([]);

    $page = ($this->page)()->callAction('approve', ['plan_id' => $this->plan->value, 'kind' => 'professional', 'agenda_color' => 'blue', 'cro_number' => '12345', 'cro_state' => 'SP'])
        ->assertHasNoErrors()->assertNotified('Cadastro aprovado. O convite foi enviado ao titular.');

    $account = ($this->accounts)()[0];
    $page->assertRedirect(AccountPage::getUrl(['clinicId' => $account->clinicId]));
    $letter = $this->invitations->last();

    expect([$account->tradeName, $account->document, $account->titularEmail, $account->planName])->toBe(['Clínica Sorriso Vivo', '11222333000181', SignupInput::EMAIL, 'Essencial'])
        ->and(($this->row)())->toMatchObject(['status' => 'approved', 'account_id' => $account->clinicId])
        ->and($letter->welcome?->trialEndsOn?->format('Y-m-d'))->toBe('2027-04-30')
        ->and($letter->welcome?->firstInvoiceOn)->toBeNull()
        ->and($letter->clinicName)->toBe('Clínica Sorriso Vivo')
        ->and(($this->audit)())->toEqual([
            ['backoffice.signup_approved', '127.0.0.1', $account->clinicId, null, ['signup_id' => $this->signup->value, 'plan_id' => $this->plan->value]],
            ['backoffice.account_plan_defined', '127.0.0.1', $account->clinicId, null, ['plan_id' => $this->plan->value]],
            ['backoffice.titular_invited', '127.0.0.1', $account->clinicId, null, []],
        ]);

    config(['database.default' => 'pgsql']);
    IdentityInput::accept($letter->token);
    $this->withHeader('Origin', config('app.url'))->postJson('/api/v1/auth/login', ['email' => SignupInput::EMAIL, 'password' => IdentityInput::PASSWORD])->assertNoContent();
});

test('RN-ASS-030: the oldest request comes first, with its alerts', function (): void {
    $this->clock->advance('P1D');
    $second = SignupInput::pending($this->server, $this->plan, ['document' => ClinicInput::OTHER_CNPJ, 'trade_name' => 'Odonto Couto', 'titular' => RAFAEL]);
    $this->clock->advance('PT25H');
    OnBackofficeRole::enter();

    $list = app(ListSignups::class)->handle();
    expect(array_map(static fn (SignupRecord $s): array => [$s->signupId->value, $s->daysPending, $s->alerts], $list))->toBe([
        [$this->signup->value, 2, []], [$second->value, 1, ['disposable_email']],
    ]);

    Livewire::test(SignupsPage::class)
        ->assertSeeInOrder(['Clínica Sorriso Vivo', 'Odonto Couto'])
        ->assertSee('Expira em 31/03/2027')->assertSee(SignupInput::EMAIL)->assertSee('Clínica Sorriso Vivo Ltda.')
        ->assertTableColumnStateSet('document', '11.222.333/0001-81', $this->signup->value)
        ->assertTableColumnStateSet('titular', 'Maria Teles', $this->signup->value)
        ->assertTableColumnStateSet('plan', 'Essencial', $this->signup->value)
        ->assertTableColumnStateSet('waiting', '2 dias', $this->signup->value)
        ->assertTableColumnStateSet('waiting', '1 dia', $second->value)
        ->assertTableColumnStateSet('alerts', ['E-mail descartável'], $second->value)
        ->assertDontSeeHtml('fi-color-danger');
});

test('RN-ASS-030: the page shows what the clinic typed', function (): void {
    OnBackofficeRole::enter();
    ($this->page)()->assertSee([
        'Plano pedido: Essencial', 'Esperando há: Hoje', 'E-mail confirmado em 01/03/2027 09:00', 'Sem decisão, expira em 31/03/2027',
        'Pessoa jurídica (CNPJ)', '11.222.333/0001-81', 'Clínica Sorriso Vivo Ltda.', 'Inscrição municipal: 1.234.567-8',
        'E-mail para nota fiscal: '.SignupInput::EMAIL, 'Rua das Acácias, 100', 'Rua das Acácias, 200', 'Maria Teles', 'Celular: 11987654321',
        'Telefone comercial: 1134567890',
        'Aceitou os Termos de Uso ('.config('site.terms_version').') e a Política de Privacidade ('.config('site.privacy_version').') em 01/03/2027 09:00',
    ])->assertSeeInOrder(['Endereço fiscal: Rua das Acácias, 100', 'Endereço comercial: Rua das Acácias, 200']);
    expect(($this->page)()->instance()->getBreadcrumbs())->toBe([SignupsPage::getUrl() => 'Cadastros', 0 => 'Clínica Sorriso Vivo']);

    Livewire::test(SignupPage::class, ['signupId' => '01936c00-0000-7000-8000-00000000dead'])->assertNotFound();
    Livewire::test(SignupPage::class, ['signupId' => 'quebrado'])->assertNotFound();
});

test('RN-ASS-030: the alerts tell what changed since the sign-up', function (): void {
    AccountInput::create(titular: AccountInput::titular(['email' => SignupInput::EMAIL]));
    IdentityInput::accept($this->invitations->last()->token);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($this->plan, false));
    OnBackofficeRole::enter();

    expect(app(GetSignup::class)->handle($this->signup)->alerts)->toBe(['document_in_use', 'email_in_use', 'trial_used', 'plan_inactive']);
    ($this->page)()->assertSee(['CPF ou CNPJ já tem conta', 'E-mail do titular já tem usuário', 'Já usou o período de teste', 'Plano pedido foi desativado']);
});

test('RN-ASS-031: the approval starts with the plan asked for; the refusal warns about the data', function (): void {
    OnBackofficeRole::enter();

    ($this->page)()->mountAction('approve')->assertActionDataSet(['plan_id' => $this->plan->value, 'kind' => 'professional'])
        ->assertMountedActionModalSee('Número do CRO');
    ($this->page)()->mountAction('reject')->assertMountedActionModalSee('Só a equipe vê. Não escreva nome, documento nem e-mail. Até 500 caracteres.');
});

test('RN-ASS-031: the final plan may be another one', function (): void {
    $other = PlanInput::create(['name' => 'Clínica', 'priceCents' => 0, 'visibleOnSite' => false]);
    OnBackofficeRole::enter();

    $created = app(ApproveSignup::class)->handle($this->signup, $other->value, new TitularProfile('collaborator'), '198.51.100.7');

    expect(app(AccountSubscriptions::class)->of([$created->clinicId])[$created->clinicId->value]->planName)->toBe('Clínica')
        // A free plan has nothing to tell about invoices.
        ->and($this->invitations->last()->welcome)->toEqual(new TitularWelcome);
});

test('RN-GER-008: the approval shows every broken field, and decides nothing', function (): void {
    OnBackofficeRole::enter();

    ($this->page)()->callAction('approve', ['plan_id' => null, 'kind' => 'professional', 'cro_number' => '12345', 'cro_state' => 'XX'])
        ->assertHasErrors(['mountedActions.0.data.plan_id', 'mountedActions.0.data.cro_state']);

    expect(($this->row)()->status)->toBe('pending')->and(($this->accounts)())->toBe([])->and(($this->audit)())->toBe([]);
});

test('RN-ASS-031: when the request cannot be approved any more, no account is left behind', function (): void {
    OnBackofficeRole::enter();
    $this->clock->setTo('2027-03-31 12:00:00');

    expect(Violated::error(fn () => app(ApproveSignup::class)->handle($this->signup, $this->plan->value, new TitularProfile('collaborator'), '198.51.100.7'))->errorCode)->toBe('SIGNUP_EXPIRED')
        ->and(($this->accounts)())->toBe([])
        ->and(($this->audit)())->toBe([]);
});

test('RN-ASS-032: refusing needs a reason, which stays inside; the titular gets the standard message', function (): void {
    OnBackofficeRole::enter();
    ($this->page)()->callAction('reject', ['reason' => ' '])->assertHasErrors(['mountedActions.0.data.reason']);
    expect(($this->row)()->status)->toBe('pending');

    ($this->page)()->callAction('reject', ['reason' => 'Telefone não atende'])->assertHasNoErrors()
        ->assertNotified('Cadastro recusado.')->assertRedirect(SignupsPage::getUrl());

    $notice = DB::connection('pgsql_system')->table('notifications.platform_email_notices')->where('type', 'subscriptions.signup_refused')->sole();
    expect(($this->row)())->toMatchObject(['status' => 'rejected', 'rejection_reason' => 'Telefone não atende'])
        ->and($notice)->toMatchObject(['recipient_email' => SignupInput::EMAIL, 'recipient_name' => 'Maria Teles', 'subject' => 'Sobre o seu cadastro no OdontoApp'])
        ->and($notice->body)->toContain('Clínica Sorriso Vivo')->not->toContain('Telefone')
        ->and(($this->audit)())->toEqual([['backoffice.signup_rejected', '127.0.0.1', null, 'Telefone não atende', ['signup_id' => $this->signup->value]]])
        ->and(app(ListSignups::class)->handle())->toBe([])
        ->and(Violated::error(fn () => app(RejectSignup::class)->handle($this->signup, 'De novo', '198.51.100.7'))->errorCode)->toBe('SIGNUP_NOT_FOUND');
});

test('RN-ASS-032: a refused request does not stop another sign-up', function (): void {
    OnBackofficeRole::run(fn () => app(RejectSignup::class)->handle($this->signup, 'Dados errados', '198.51.100.7'));

    expect(SignupInput::pending($this->server, $this->plan)->value)->not->toBe($this->signup->value);
});

test('RN-ASS-033: more than 20 days waiting stands out', function (): void {
    OnBackofficeRole::enter();
    $late = fn (): bool => app(GetSignup::class)->handle($this->signup)->isLate();

    $this->clock->setTo('2027-03-22 11:59:59');
    expect($late())->toBeFalse();
    $this->clock->setTo('2027-03-22 12:00:00');
    expect($late())->toBeTrue();
    Livewire::test(SignupsPage::class)->assertSee('21 dias')->assertSeeHtml('fi-color-danger');
});

test('RN-ASS-041: the same CNPJ gets no second trial: the first cycle starts on the approval (CA-ASS-006)', function (): void {
    $first = AccountInput::create(titular: AccountInput::titular(['email' => 'antiga@sorriso.example']));
    // The first account changed its document, so the CNPJ is free again.
    DB::connection('pgsql_backoffice')->table('subscriptions.signups')->delete();
    AsOperator::run(static fn () => OnBackofficeRole::run(static fn () => app(ClinicAccounts::class)->changeContractor($first, AccountInput::contractor(['document' => ClinicInput::OTHER_CNPJ]), 'Trocou de empresa')));
    $signup = SignupInput::pending($this->server, $this->plan);
    OnBackofficeRole::enter();

    expect(app(GetSignup::class)->handle($signup)->alerts)->toBe(['trial_used']);
    $created = app(ApproveSignup::class)->handle($signup, $this->plan->value, new TitularProfile('collaborator'), '198.51.100.7');
    $subscription = app(AccountSubscriptions::class)->of([$created->clinicId])[$created->clinicId->value];

    expect($subscription->trialEndsOn->format('Y-m-d'))->toBe('2027-02-28')
        ->and($subscription->firstCycleOn->format('Y-m-d'))->toBe('2027-03-01')
        ->and($this->invitations->last()->welcome?->trialEndsOn)->toBeNull()
        ->and($this->invitations->last()->welcome?->firstInvoiceOn?->format('Y-m-d'))->toBe('2027-03-01');
});

test('RN-ASS-034: without an operator nothing is read nor decided', function (): void {
    app(OperatorSession::class)->end();
    OnBackofficeRole::enter();

    foreach ([
        fn () => app(ListSignups::class)->handle(),
        fn () => app(GetSignup::class)->handle($this->signup),
        fn () => app(ApproveSignup::class)->handle($this->signup, $this->plan->value, new TitularProfile('collaborator'), '198.51.100.7'),
        fn () => app(RejectSignup::class)->handle($this->signup, 'Motivo', '198.51.100.7'),
    ] as $call) {
        expect(Violated::error($call)->errorCode)->toBe('OPERATOR_REQUIRED');
    }
});
