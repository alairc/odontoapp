<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Livewire\Livewire;
use OdontoApp\Backoffice\Application\Accounts\ListAccounts;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountForm;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ConfirmsStepUp;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\CreateAccountPage;
use OdontoApp\Backoffice\Interfaces\Http\Middleware\GuardBackofficeHost;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\BackofficeHttp;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\RecordingTitularChangeMailer;
use Tests\Support\Subscriptions\PlanInput;

/*
 * The screens of the accounts (RN-BKO-020 to RN-BKO-025, ADR-0016 §6):
 * Livewire::test for the forms and the actions, HTTP for the pages behind the
 * login, the host guard and the backoffice role (T-099).
 */

mutates(AccountsPage::class, CreateAccountPage::class, AccountPage::class, AccountForm::class, AccountView::class, ConfirmsStepUp::class, GuardBackofficeHost::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock(Operators::NOW, 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
    $this->invitations = IdentityInput::mailer();
    $this->notices = RecordingTitularChangeMailer::install();
    $this->secret = BackofficeFlow::enrolled()['secret'];
    // A new code of the authenticator: the one of the login is not accepted twice.
    $this->freshCode = function (): string {
        $this->clock->advance('PT1M');

        return BackofficeFlow::code($this->secret);
    };
    $this->form = [
        'plan_id' => PlanInput::any()->value,
        'contractor_type' => 'company',
        'legal_name' => 'Clínica Sorriso Exemplo Ltda.',
        'document' => ClinicInput::CNPJ,
        'municipal_registration' => '1.234.567-8',
        'trade_name' => 'Clínica Sorriso',
        'commercial_phone' => '(11) 3456-7890',
        'invoice_email' => '',
        'time_zone' => 'America/Sao_Paulo',
        'fiscal_address' => ClinicInput::address(),
        'same_address' => true,
        'titular' => ['name' => 'Maria Teles', 'email' => IdentityInput::TITULAR_EMAIL, 'kind' => 'professional', 'agenda_color' => 'blue', 'cro_number' => '12345', 'cro_state' => 'SP'],
    ];
});

test('RN-BKO-020: the operator creates an account on the screen; a blank invoice e-mail is the titular\'s', function (): void {
    OnBackofficeRole::enter();

    $page = Livewire::test(CreateAccountPage::class)
        ->fillForm($this->form)
        ->call('create')
        ->assertHasNoErrors();

    $clinicId = app(ListAccounts::class)->handle('', 1)->items[0]->clinicId;
    $page->assertRedirect(AccountPage::getUrl(['clinicId' => $clinicId]));

    Livewire::test(AccountsPage::class)->assertSee('Clínica Sorriso')->assertSee('11.222.333/0001-81')->assertSee('Convite enviado');

    expect($this->invitations->last()->email)->toBe(IdentityInput::TITULAR_EMAIL);

    Livewire::test(AccountPage::class, ['clinicId' => $clinicId])
        ->assertSee('E-mail para nota fiscal: '.IdentityInput::TITULAR_EMAIL)
        ->assertSee('Endereço comercial: Rua das Acácias, 100, Sala 2')
        ->assertActionVisible('resendInvitation')
        ->assertActionHidden('changeTitular');
});

test('RN-GER-008: the screen shows every broken field at once, each under its field', function (): void {
    OnBackofficeRole::enter();

    Livewire::test(CreateAccountPage::class)
        ->fillForm([
            ...$this->form,
            'document' => '11.222.333/0001-00',
            'trade_name' => '',
            'same_address' => false,
            'commercial_address' => ClinicInput::address(['cep' => '1']),
            'invoice_email' => 'nota@fiscal.example',
        ])
        ->call('create')
        ->assertHasErrors(['data.document', 'data.trade_name', 'data.commercial_address.cep']);

    Livewire::test(CreateAccountPage::class)
        ->fillForm([...$this->form, 'titular' => ['name' => '', 'email' => 'sem-arroba', 'kind' => 'professional']])
        ->call('create')
        ->assertHasErrors(['data.titular.name', 'data.titular.email']);

    expect($this->invitations->letters)->toBe([]);
});

test('RN-BKO-021: the list searches by the e-mail of the titular and links to the account', function (): void {
    AccountInput::create();
    AccountInput::create(
        AccountInput::contractor(['type' => 'individual', 'legalName' => 'Ana Maria Exemplo', 'document' => ClinicInput::CPF, 'municipalRegistration' => null]),
        AccountInput::profile(['tradeName' => 'Consultório Ana Maria']),
        AccountInput::titular(['email' => 'ana.maria@consultorio.example']),
    );
    OnBackofficeRole::enter();

    Livewire::test(AccountsPage::class)
        ->assertSee('Clínica Sorriso')->assertSee('Consultório Ana Maria')->assertSee('529.982.247-25')
        ->searchTable('ana.maria@')
        ->assertSee('Consultório Ana Maria')
        ->assertDontSee('Clínica Sorriso');
});

test('RN-BKO-022: the operator edits the profile in the modal', function (): void {
    $clinic = AccountInput::create();
    OnBackofficeRole::enter();

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->assertSee('Clínica Sorriso')
        ->callAction('editProfile', data: ['trade_name' => 'Sorriso Maria Teles', 'time_zone' => 'America/Manaus'])
        ->assertHasNoErrors()
        ->assertSee('Sorriso Maria Teles')
        ->assertSee('Amazonas (America/Manaus)');
});

test('RN-BKO-021: the page of the account shows the contractor, the profile, the titular and the plan in full', function (): void {
    $clinic = AccountInput::create(null, AccountInput::profile(['commercialAddress' => ClinicInput::address(['street' => 'Rua Nova', 'complement' => null])]));
    OnBackofficeRole::enter();

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->assertSeeInOrder([
            'Tipo: Pessoa jurídica (CNPJ)',
            'CPF/CNPJ: 11.222.333/0001-81',
            'Razão social: Clínica Sorriso Exemplo Ltda.',
            'Inscrição municipal: 1.234.567-8',
            'Telefone comercial: ',
            'E-mail para nota fiscal: financeiro@sorriso.example',
            'Fuso horário: Brasília (America/Sao_Paulo)',
            'Cadastro: 13/12/2026 07:00',
            'Endereço fiscal: Rua das Acácias, 100, Sala 2 · Jardim Exemplo · São Paulo/SP · CEP ',
            'Endereço comercial: Rua Nova, 100 · Jardim Exemplo · São Paulo/SP · CEP ',
            'Plano: Essencial, versão 1',
            'Preço: R$ 199,90 por mês',
            'Dentistas: 2 · Usuários: 5 · Exames: 20 GB',
            'Em teste até 11/02/2027',
            'Primeiro ciclo a partir de 12/02/2027',
            'Situação: Convite enviado',
            'Maria Teles · '.IdentityInput::TITULAR_EMAIL,
            'Convite válido até 16/12/2026 07:00',
            'Usuários (0)',
            'Nenhum usuário ainda.',
        ]);
});

test('RN-GER-008: a broken profile keeps the modal open with the error under the field', function (): void {
    $clinic = AccountInput::create();
    OnBackofficeRole::enter();

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('editProfile', data: ['commercial_phone' => '12'])
        ->assertHasErrors(['mountedActions.0.data.commercial_phone'])
        ->assertSee('Clínica Sorriso');
});

test('RN-BKO-016: changing the contractor asks the code of the authenticator; a wrong code changes nothing', function (): void {
    $clinic = AccountInput::create();
    OnBackofficeRole::enter();
    $individual = ['contractor_type' => 'individual', 'legal_name' => 'Maria Teles', 'document' => ClinicInput::CPF, 'municipal_registration' => null, 'reason' => 'Passou a atender como pessoa física.'];

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('changeContractor', data: [...$individual, 'code' => '000000'])
        ->assertHasErrors(['mountedActions.0.data.code'])
        ->assertSee('11.222.333/0001-81');

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('changeContractor', data: [...$individual, 'reason' => '', 'code' => ($this->freshCode)()])
        ->assertHasErrors(['mountedActions.0.data.reason']);

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('changeContractor', data: [...$individual, 'code' => ($this->freshCode)()])
        ->assertHasNoErrors()
        ->assertSee('529.982.247-25')
        ->assertSee('Nome completo: Maria Teles');
});

test('RN-BKO-021: the invitation of the titular is resent from the account, with the e-mail corrected', function (): void {
    $clinic = AccountInput::create();
    OnBackofficeRole::enter();

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->assertActionVisible('resendInvitation')
        ->callAction('resendInvitation', data: ['email' => 'maria.correta@sorriso.example', 'agenda_color' => ''])
        ->assertHasErrors(['mountedActions.0.data.agenda_color']);

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('resendInvitation', data: ['email' => 'maria.correta@sorriso.example', 'agenda_color' => 'green'])
        ->assertHasNoErrors()
        ->assertSee('maria.correta@sorriso.example');

    expect($this->invitations->letters)->toHaveCount(2)
        ->and($this->invitations->last()->email)->toBe('maria.correta@sorriso.example');
});

test('RN-BKO-025: the operator changes the titular to another user, with reason and code', function (): void {
    $clinic = AccountInput::create();
    $maria = IdentityInput::accept($this->invitations->last()->token);
    $rui = IdentityInput::professionalOf($clinic, $maria);
    OnBackofficeRole::enter();

    $page = Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->assertActionHidden('resendInvitation')
        ->assertActionVisible('changeTitular');

    $page->callAction('changeTitular', data: ['new_titular' => '', 'reason' => 'Venda', 'code' => ($this->freshCode)()])
        ->assertHasErrors(['mountedActions.0.data.new_titular']);

    Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->callAction('changeTitular', data: ['new_titular' => $rui->value, 'reason' => 'A Dra. Maria vendeu a clínica.', 'code' => ($this->freshCode)()])
        ->assertHasNoErrors()
        ->assertSee('Rui Almeida · rui.dentista@sorriso.example · Profissional · titular');

    expect($this->notices->notices)->toHaveCount(1);
});

test('RN-BKO-021: the account pages answer over HTTP behind the login, on the backoffice role', function (): void {
    $clinic = AccountInput::create();
    $session = BackofficeHttp::handOverSession();
    $get = fn (string $path) => $this->withCookie(BackofficeHttp::COOKIE, $session)->get(BackofficeHttp::URL.$path);

    $get('/contas')->assertOk()->assertSee('Clínica Sorriso')->assertSee('Nova conta');
    $get('/contas/nova')->assertOk()->assertSee('Contratante')->assertSee('Titular');
    $get('/contas/'.$clinic->value)->assertOk()->assertSee('Clínica Sorriso')->assertSee('Reenviar convite')->assertDontSee('Trocar titular');
    $get('/contas/01936a00-0000-7000-8000-0000000000ff')->assertNotFound();
    $get('/contas/nao-e-um-id')->assertNotFound();

    // The request ended: the next one is the application's again.
    expect(config('database.default'))->toBe('pgsql');
});

test('RN-BKO-001: without a login the account pages send to the login', function (string $path): void {
    BackofficeHttp::handOverSession();

    $this->get(BackofficeHttp::URL.$path)->assertRedirect();
})->with(['/contas', '/contas/nova', '/contas/01936a00-0000-7000-8000-0000000000ff']);
