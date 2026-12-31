<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OdontoApp\Backoffice\Application\Plans\ChangeSubscriptionPlanAvailability;
use OdontoApp\Backoffice\Application\Plans\CreateSubscriptionPlan;
use OdontoApp\Backoffice\Application\Plans\GetPlan;
use OdontoApp\Backoffice\Application\Plans\ListPlans;
use OdontoApp\Backoffice\Application\Plans\UpdateSubscriptionPlan;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\CreateAccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\CreatePlanPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\PlanPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\PlansPage;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanForm;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanSelect;
use OdontoApp\Backoffice\Interfaces\Filament\Plans\PlanView;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\BackofficeHttp;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\PlanInput;

/*
 * The screens of the plans (RN-BKO-019, RN-ASS-001 to RN-ASS-006) and the plan
 * on the screens of the accounts (RN-ASS-025, RN-ASS-043).
 */

mutates(
    PlansPage::class, CreatePlanPage::class, PlanPage::class, PlanForm::class, PlanView::class, PlanSelect::class, AccountPage::class, CreateAccountPage::class,
    ListPlans::class, GetPlan::class, CreateSubscriptionPlan::class, UpdateSubscriptionPlan::class, ChangeSubscriptionPlanAvailability::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock(Operators::NOW, 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
    IdentityInput::mailer();
    $this->secret = BackofficeFlow::enrolled()['secret'];
    // A new code of the authenticator: the one of the login is not accepted twice.
    $this->freshCode = function (): string {
        $this->clock->advance('PT1M');

        return BackofficeFlow::code($this->secret);
    };
    $this->form = [
        'name' => 'Clínica',
        'description' => 'Para clínicas com até cinco dentistas.',
        'price' => '1.299,9',
        'billing_period' => 'monthly',
        'max_professionals' => '5',
        'max_users' => '12',
        'max_exam_storage_gb' => '',
        'visible_on_site' => true,
    ];
    $this->audit = static fn (): array => array_map(
        static fn (object $row): array => [$row->action, $row->ip, $row->affected_clinic_id, json_decode($row->metadata, true)],
        DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'like', 'backoffice.plan%')->orderBy('occurred_at')->orderByRaw('ctid')->get()->all(),
    );
});

test('RN-ASS-001: the operator creates a plan with the code of the authenticator', function (): void {
    OnBackofficeRole::enter();

    $page = Livewire::test(CreatePlanPage::class)
        ->fillForm([...$this->form, 'code' => ($this->freshCode)()])
        ->call('create')
        ->assertHasNoErrors();

    $plan = app(ListPlans::class)->handle()[0];
    $page->assertRedirect(PlanPage::getUrl(['planId' => $plan->planId->value]));

    expect($plan->plan->priceCents)->toBe(129990)
        ->and([$plan->plan->maxProfessionals, $plan->plan->maxUsers, $plan->plan->maxExamStorageGb, $plan->plan->visibleOnSite])->toBe([5, 12, null, true])
        ->and(($this->audit)())->toEqual([['backoffice.plan_created', BackofficeFlow::IP, null, ['plan_id' => $plan->planId->value, 'price_cents' => 129990]]]);

    Livewire::test(PlansPage::class)
        ->assertSee('Clínica')->assertSee('R$ 1.299,90 por mês')->assertSee('Aparece')->assertSee('Ativo')
        ->assertSee('Dentistas: 5 · Usuários: 12 · Exames: ilimitado');
});

test('RN-BKO-016: a wrong code creates no plan', function (): void {
    OnBackofficeRole::enter();

    Livewire::test(CreatePlanPage::class)
        ->fillForm([...$this->form, 'code' => '000000'])
        ->call('create')
        ->assertHasErrors(['data.code']);

    expect(app(ListPlans::class)->handle())->toBe([]);
});

test('RN-GER-008: the screen shows every broken field of the plan at once', function (array $state, array $errors): void {
    OnBackofficeRole::enter();

    Livewire::test(CreatePlanPage::class)
        ->fillForm([...$this->form, ...$state, 'code' => ($this->freshCode)()])
        ->call('create')
        ->assertHasErrors($errors);

    expect(app(ListPlans::class)->handle())->toBe([]);
})->with([
    'blank' => [['name' => '', 'description' => '', 'price' => '', 'billing_period' => null], ['data.name', 'data.description', 'data.price', 'data.billing_period']],
    'not numbers' => [['price' => 'cem', 'max_professionals' => 'dois', 'max_users' => '1,5', 'max_exam_storage_gb' => '0'], ['data.price', 'data.max_professionals', 'data.max_users', 'data.max_exam_storage_gb']],
    'free on the site' => [['price' => '0'], ['data.price']],
]);

test('RN-ASS-002: the price typed is read in cents', function (string $typed, ?int $cents): void {
    expect(PlanForm::data(['price' => $typed])->priceCents)->toBe($cents);
})->with([
    ['199,90', 19990], ['199,9', 19990], ['199', 19900], ['1.234,56', 123456], ['1.234.567,00', 123456700], [' 0 ', 0], ['0,05', 5], ['', null],
    ['199.90', -1], ['1.23,00', -1], ['-5', -1], ['199,905', -1], ['R$ 10', -1],
]);

test('RN-ASS-005: editing the price shows the new version and keeps the old one', function (): void {
    $id = PlanInput::create();
    AccountInput::create(plan: $id);
    OnBackofficeRole::enter();

    Livewire::test(PlanPage::class, ['planId' => $id->value])
        ->assertSee('Contas neste plano: 1')
        ->callAction('edit', data: ['price' => '249,90', 'code' => ($this->freshCode)()])
        ->assertHasNoErrors()
        ->assertSee('Preço: R$ 249,90 por mês')
        ->assertSee('Versão 2 · desde 13/12/2026 · R$ 249,90 por mês · Dentistas: 2 · Usuários: 5 · Exames: 20 GB · Contas: 0')
        ->assertSee('Versão 1 · desde 13/12/2026 · R$ 199,90 por mês · Dentistas: 2 · Usuários: 5 · Exames: 20 GB · Contas: 1')
        // The page saw the change: a second edit is not a conflict.
        ->callAction('edit', data: ['name' => 'Essencial 2027', 'code' => ($this->freshCode)()])
        ->assertHasNoErrors()
        ->assertSee('Essencial 2027');

    expect(($this->audit)())->toEqual([
        ['backoffice.plan_updated', BackofficeFlow::IP, null, ['plan_id' => $id->value, 'plan_version' => 2, 'price_cents' => 24990]],
        ['backoffice.plan_updated', BackofficeFlow::IP, null, ['plan_id' => $id->value, 'plan_version' => 2, 'price_cents' => 24990]],
    ]);
});

test('RN-ASS-005: a plan changed by someone else since the page opened is not overwritten', function (): void {
    $id = PlanInput::create();
    OnBackofficeRole::enter();
    $page = Livewire::test(PlanPage::class, ['planId' => $id->value]);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($id, PlanInput::data(['priceCents' => 5000]), 1));

    $page->callAction('edit', data: ['price' => '1,00', 'code' => ($this->freshCode)()])->assertNotified('Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');

    expect(PlanInput::find($id)->plan->priceCents)->toBe(5000);
});

test('RN-ASS-006: the operator deactivates a plan, which leaves the choice of new accounts, and activates it again', function (): void {
    $id = PlanInput::create();
    OnBackofficeRole::enter();
    Livewire::test(CreateAccountPage::class)->assertSee('Essencial · R$ 199,90 por mês');

    $page = Livewire::test(PlanPage::class, ['planId' => $id->value])->assertActionHidden('activate');
    $page->callAction('deactivate', data: ['code' => '000000'])->assertHasErrors(['mountedActions.0.data.code']);

    Livewire::test(PlanPage::class, ['planId' => $id->value])
        ->callAction('deactivate', data: ['code' => ($this->freshCode)()])
        ->assertHasNoErrors()
        ->assertSee('Desativado')
        ->assertActionHidden('deactivate')
        ->assertActionVisible('activate');
    Livewire::test(CreateAccountPage::class)->assertDontSee('Essencial · R$ 199,90 por mês');

    Livewire::test(PlanPage::class, ['planId' => $id->value])
        ->callAction('activate', data: ['code' => ($this->freshCode)()])
        ->assertHasNoErrors()
        ->assertActionVisible('deactivate');

    expect(($this->audit)())->toEqual([
        ['backoffice.plan_deactivated', BackofficeFlow::IP, null, ['plan_id' => $id->value]],
        ['backoffice.plan_activated', BackofficeFlow::IP, null, ['plan_id' => $id->value]],
    ]);
});

test('RN-ASS-025: a new account without a plan is refused under the field', function (): void {
    OnBackofficeRole::enter();

    Livewire::test(CreateAccountPage::class)->call('create')->assertHasErrors(['data.plan_id', 'data.titular.name']);
});

test('RN-ASS-025: an account older than the plans shows "Sem plano" and gets one on its page', function (): void {
    $clinic = ClinicInput::register();
    $plan = PlanInput::create(['priceCents' => 0, 'visibleOnSite' => false, 'maxUsers' => 1500]);
    OnBackofficeRole::enter();

    Livewire::test(AccountsPage::class)->assertSee('Sem plano');
    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->assertSee('Sem plano')->assertActionHidden('extendTrial')
        ->callAction('definePlan', data: ['plan_id' => ''])
        ->assertHasErrors(['mountedActions.0.data.plan_id']);

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('definePlan', data: ['plan_id' => $plan->value])
        ->assertHasNoErrors()
        ->assertSee('Plano: Essencial, versão 1')
        ->assertSee('Preço: Cortesia, sem fatura')
        ->assertSee('Usuários: 1.500')
        ->assertActionHidden('definePlan')
        ->assertActionVisible('extendTrial');
    Livewire::test(AccountsPage::class)->assertSee('Essencial')->assertDontSee('Sem plano');
});

test('RN-ASS-043: the operator extends the trial on the page of the account, with a reason', function (): void {
    $clinic = AccountInput::create();
    OnBackofficeRole::enter();

    // 13/12/2026 + 60 days.
    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->assertSee('Em teste até 11/02/2027')
        ->callAction('extendTrial', data: ['trial_ends_on' => '2027-03-15', 'reason' => ''])
        ->assertHasErrors(['mountedActions.0.data.reason']);
    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('extendTrial', data: ['trial_ends_on' => '2027-02-11', 'reason' => 'Negociação'])
        ->assertHasErrors(['mountedActions.0.data.trial_ends_on']);
    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('extendTrial', data: ['trial_ends_on' => '2027-03-15', 'reason' => 'Negociação comercial'])
        ->assertHasNoErrors()
        ->assertSee('Em teste até 15/03/2027')
        ->assertSee('Primeiro ciclo a partir de 16/03/2027');
});

test('RN-ASS-005: the page of the account tells when the plan has a newer version', function (): void {
    $plan = PlanInput::create();
    $clinic = AccountInput::create(plan: $plan);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($plan, PlanInput::data(['priceCents' => 24990, 'billingPeriod' => 'yearly']), 1));
    OnBackofficeRole::enter();

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->assertSee('Plano: Essencial, versão 1 (o plano já está na versão 2)')
        ->assertSee('Preço: R$ 199,90 por mês');
    Livewire::test(PlanPage::class, ['planId' => $plan->value])->assertSee('Preço: R$ 249,90 por ano');
});

test('RN-BKO-019: the plan pages answer over HTTP behind the login, on the backoffice role', function (): void {
    $id = PlanInput::create();
    $session = BackofficeHttp::handOverSession();
    $get = fn (string $path) => $this->withCookie(BackofficeHttp::COOKIE, $session)->get(BackofficeHttp::URL.$path);

    $get('/planos')->assertOk()->assertSee('Essencial')->assertSee('Novo plano');
    $get('/planos/novo')->assertOk()->assertSee('Preço e limites');
    $get('/planos/'.$id->value)->assertOk()->assertSee('Versões');
    $get('/planos/01936a00-0000-7000-8000-0000000000ff')->assertNotFound();
    $get('/planos/nao-e-um-id')->assertNotFound();
});

test('RN-BKO-001: without a login the plan pages send to the login', function (string $path): void {
    BackofficeHttp::handOverSession();

    $this->get(BackofficeHttp::URL.$path)->assertRedirect();
})->with(['/planos', '/planos/novo', '/planos/01936a00-0000-7000-8000-0000000000ff']);

test('T-099: without an operator in the session no plan use case runs', function (): void {
    $id = PlanInput::create();
    app(OperatorSession::class)->end();
    $calls = [
        fn () => app(ListPlans::class)->handle(),
        fn () => app(GetPlan::class)->handle($id),
        fn () => app(CreateSubscriptionPlan::class)->handle(PlanInput::data(), AccountInput::IP),
        fn () => app(UpdateSubscriptionPlan::class)->handle($id, PlanInput::data(), 1, AccountInput::IP),
        fn () => app(ChangeSubscriptionPlanAvailability::class)->handle($id, false, AccountInput::IP),
    ];

    foreach ($calls as $call) {
        expect(Violated::error(fn () => OnBackofficeRole::run($call))->errorCode)->toBe('OPERATOR_REQUIRED');
    }
});
