<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OdontoApp\Backoffice\Application\Accounts\ListAccounts;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountForm;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Concerns\ConfirmsStepUp;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\CreateAccountPage;
use OdontoApp\Backoffice\Interfaces\Http\Middleware\GuardBackofficeHost;
use OdontoApp\Clinics\Contracts\Accounts\ContractorData;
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
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Subscriptions\SituationInput;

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
    // Every section heading and text of the page, in the order of the screen.
    $this->texts = static fn (Testable $page): array => array_values(array_filter(array_map(
        static fn (object $component): ?string => match (true) {
            $component instanceof Section => '# '.$component->getHeading(),
            $component instanceof Text => (string) $component->getContent(),
            default => null,
        },
        $page->instance()->getSchema('content')->getFlatComponents(),
    ), is_string(...)));
    // The label of every visible field of a schema, by its state path.
    $this->labels = static fn (Testable $page, string $schema): array => array_map(
        static fn (Field $field): string => (string) $field->getLabel(),
        $page->instance()->getSchema($schema)->getFlatFields(),
    );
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

test('RN-BKO-021: the page of a company shows its registration, its titular and its users', function (): void {
    $clinic = AccountInput::create(profile: AccountInput::profile([
        'commercialAddress' => ClinicInput::address(['street' => 'Avenida Central', 'number' => '2000', 'complement' => null]),
    ]));
    OnBackofficeRole::enter();

    $page = Livewire::test(AccountPage::class, ['clinicId' => $clinic->value]);

    expect(($this->texts)($page))->toBe([
        '# Contratante',
        'Tipo: Pessoa jurídica (CNPJ)',
        'CPF/CNPJ: 11.222.333/0001-81',
        'Razão social: Clínica Sorriso Exemplo Ltda.',
        'Inscrição municipal: 1.234.567-8',
        '# Perfil',
        'Telefone comercial: 1134567890',
        'E-mail para nota fiscal: financeiro@sorriso.example',
        'Fuso horário: Brasília (America/Sao_Paulo)',
        'Cadastro: 13/12/2026 07:00',
        'Endereço fiscal: Rua das Acácias, 100, Sala 2 · Jardim Exemplo · São Paulo/SP · CEP 01310100',
        'Endereço comercial: Avenida Central, 2000 · Jardim Exemplo · São Paulo/SP · CEP 01310100',
        '# Situação',
        'Em teste',
        '# Assinatura',
        'Plano: Essencial, versão 1',
        'Preço: R$ 199,90 por mês',
        'Dentistas: 2 · Usuários: 5 · Exames: 20 GB',
        'Em teste até 11/02/2027',
        'Primeiro ciclo a partir de 12/02/2027',
        'Próxima fatura em 12/02/2027',
        '# Uso',
        'Ainda não contado. A contagem roda uma vez por dia, de madrugada.',
        '# Titular',
        'Situação: Convite enviado',
        'Maria Teles · '.IdentityInput::TITULAR_EMAIL,
        'Convite válido até 16/12/2026 07:00',
        '# Usuários (0)',
        'Nenhum usuário ainda.',
    ])->and($page->instance()->getBreadcrumbs())->toBe([AccountsPage::getUrl() => 'Contas', 0 => 'Clínica Sorriso']);
});

test('RN-BKO-021: the page of a person shows the CPF, the dash of what is missing and who is the titular', function (): void {
    $clinic = AccountInput::create(AccountInput::contractor(['type' => 'individual', 'legalName' => 'Maria Teles', 'document' => ClinicInput::CPF, 'municipalRegistration' => null]));
    $maria = IdentityInput::accept($this->invitations->last()->token);
    IdentityInput::professionalOf($clinic, $maria);
    OnBackofficeRole::enter();

    $texts = ($this->texts)(Livewire::test(AccountPage::class, ['clinicId' => $clinic->value]));

    expect(array_slice($texts, 0, 5))->toBe([
        '# Contratante',
        'Tipo: Pessoa física (CPF)',
        'CPF/CNPJ: 529.982.247-25',
        'Nome completo: Maria Teles',
        'Inscrição municipal: —',
    ])->and(array_slice($texts, array_search('# Titular', $texts, true), 4))->toBe([
        '# Titular',
        'Situação: Ativo',
        'Maria Teles · '.IdentityInput::TITULAR_EMAIL,
        '# Usuários (2)',
    ])->and(array_slice($texts, -2))->toEqualCanonicalizing([
        'Maria Teles · '.IdentityInput::TITULAR_EMAIL.' · Profissional · titular',
        'Rui Almeida · rui.dentista@sorriso.example · Profissional',
    ]);
});

test('RN-BKO-022: the modals open filled with the data of the account', function (): void {
    $clinic = AccountInput::create();
    OnBackofficeRole::enter();
    $page = static fn (): Testable => Livewire::test(AccountPage::class, ['clinicId' => $clinic->value]);

    $page()->mountAction('editProfile')->assertActionDataSet([
        'trade_name' => 'Clínica Sorriso',
        'invoice_email' => 'financeiro@sorriso.example',
        'time_zone' => 'America/Sao_Paulo',
        'same_address' => true,
    ])->callMountedAction()->assertHasNoErrors()->assertNotified('Dados salvos.');

    $page()->mountAction('changeContractor')->assertActionDataSet([
        'contractor_type' => 'company',
        'legal_name' => 'Clínica Sorriso Exemplo Ltda.',
        'municipal_registration' => '1.234.567-8',
    ])->assertMountedActionModalSee('Fica na auditoria. Até 500 caracteres.');
});

test('RN-BKO-020: the new account starts as a company in Brasília time, with one address and a professional titular', function (): void {
    OnBackofficeRole::enter();

    $page = Livewire::test(CreateAccountPage::class)
        ->assertSchemaStateSet(['contractor_type' => 'company', 'time_zone' => 'America/Sao_Paulo', 'same_address' => true, 'titular.kind' => 'professional'], 'form')
        ->assertSee('Criar conta')
        ->assertSee('Cancelar');

    expect(array_values(($this->labels)($page, 'form')))->toBe([
        'Tipo', 'CNPJ', 'Razão social', 'Inscrição municipal',
        'Nome fantasia', 'Telefone comercial', 'E-mail para nota fiscal', 'Fuso horário',
        'CEP', 'Logradouro', 'Número', 'Complemento', 'Bairro', 'Cidade', 'UF',
        'Igual ao endereço fiscal',
        'Plano',
        'Nome', 'E-mail', 'Tipo', 'Cor da agenda', 'Número do CRO', 'UF do CRO',
    ]);

    // A person, another commercial address, a titular who does not attend.
    $page->fillForm(['contractor_type' => 'individual', 'same_address' => false, 'titular' => ['kind' => 'collaborator']]);

    expect(array_values(($this->labels)($page, 'form')))->toBe([
        'Tipo', 'CPF', 'Nome completo', 'Inscrição municipal',
        'Nome fantasia', 'Telefone comercial', 'E-mail para nota fiscal', 'Fuso horário',
        'CEP', 'Logradouro', 'Número', 'Complemento', 'Bairro', 'Cidade', 'UF',
        'Igual ao endereço fiscal',
        'CEP', 'Logradouro', 'Número', 'Complemento', 'Bairro', 'Cidade', 'UF',
        'Plano',
        'Nome', 'E-mail', 'Tipo',
    ]);
});

test('RN-BKO-020: a blank invoice e-mail is the titular\'s and the operator is told the invitation went out', function (): void {
    OnBackofficeRole::enter();

    Livewire::test(CreateAccountPage::class)
        ->fillForm([...$this->form, 'invoice_email' => '   '])
        ->call('create')
        ->assertHasNoErrors()
        ->assertNotified('Conta criada. O convite foi enviado ao titular.');

    $clinicId = app(ListAccounts::class)->handle('', 1)->items[0]->clinicId;

    Livewire::test(AccountPage::class, ['clinicId' => $clinicId])->assertSee('E-mail para nota fiscal: '.IdentityInput::TITULAR_EMAIL);
});

test('RN-GER-008: with one address the errors of the commercial address show under the fiscal one', function (): void {
    $address = static fn (string $from, string $to): array => [
        $from => "form.{$to}.cep",
        "{$from}.cep" => "form.{$to}.cep",
        "{$from}.street" => "form.{$to}.street",
        "{$from}.number" => "form.{$to}.number",
        "{$from}.complement" => "form.{$to}.complement",
        "{$from}.district" => "form.{$to}.district",
        "{$from}.city" => "form.{$to}.city",
        "{$from}.state" => "form.{$to}.state",
    ];
    $account = [
        'contractor_type' => 'form.contractor_type',
        'legal_name' => 'form.legal_name',
        'document' => 'form.document',
        'municipal_registration' => 'form.municipal_registration',
        'trade_name' => 'form.trade_name',
        'commercial_phone' => 'form.commercial_phone',
        'invoice_email' => 'form.invoice_email',
        'time_zone' => 'form.time_zone',
    ];
    $titular = static fn (string $path): array => [
        'name' => "{$path}.name",
        'email' => "{$path}.email",
        'kind' => "{$path}.kind",
        'agenda_color' => "{$path}.agenda_color",
        'cro_number' => "{$path}.cro_number",
        'cro_state' => "{$path}.cro_state",
    ];

    expect(AccountForm::errorFields('form'))->toBe([
        ...$account, ...$address('fiscal_address', 'fiscal_address'), ...$address('commercial_address', 'commercial_address'), ...$titular('form.titular'),
    ])->and(AccountForm::errorFields('form', true, ''))->toBe([
        ...$account, ...$address('fiscal_address', 'fiscal_address'), ...$address('commercial_address', 'fiscal_address'), ...$titular('form'),
    ]);
});

test('RN-BKO-022: the form of an account goes to the modules trimmed, blank as absent, and comes back the same', function (): void {
    $contractor = AccountInput::contractor();
    $profile = AccountInput::profile(['commercialAddress' => ClinicInput::address(['number' => '200'])]);
    $filled = AccountForm::fill($contractor, $profile);

    expect(AccountForm::contractor($filled))->toEqual($contractor)
        ->and(AccountForm::profile($filled))->toEqual($profile)
        ->and($filled['same_address'])->toBeFalse()
        ->and(AccountForm::fill($contractor, AccountInput::profile())['same_address'])->toBeTrue()
        ->and(AccountForm::contractor(['document' => ['a', 'list'], 'municipal_registration' => '  ']))->toEqual(new ContractorData('', '', '', null))
        ->and(AccountForm::contractor(['municipal_registration' => ' 123 '])->municipalRegistration)->toBe('123');

    unset($filled['same_address']);
    expect(AccountForm::profile($filled)->commercialAddress['number'])->toBe('200');
});

test('RN-BKO-021: a row of the list shows the titular, how many users and the day of the registration', function (): void {
    $clinic = AccountInput::create();
    OnBackofficeRole::enter();
    $list = Livewire::test(AccountsPage::class);

    foreach (['titular' => 'Maria Teles', 'titular_state' => 'invited', 'users_count' => 0, 'registered_at' => '13/12/2026'] as $column => $value) {
        $list->assertTableColumnStateSet($column, $value, $clinic->value);
    }
});

test('RN-BKO-021: a document out of the size of its type shows as it is', function (): void {
    expect(AccountView::document('individual', '529'))->toBe('529')
        ->and(AccountView::document('company', '52998224725'))->toBe('52998224725')
        ->and(AccountView::document('company', '12ABC34501DE35'))->toBe('12.ABC.345/01DE-35')
        ->and(AccountView::contractorType('other'))->toBe('other');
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

test('RN-NOT-006: the operator is told when the invitation was made but its e-mail did not go out', function (): void {
    OnBackofficeRole::enter();
    $this->invitations->works = false;

    Livewire::test(CreateAccountPage::class)->fillForm($this->form)->call('create')->assertHasNoErrors()
        ->assertNotified('Conta criada, mas o convite do titular não foi enviado.');

    $clinicId = app(ListAccounts::class)->handle('', 1)->items[0]->clinicId;
    $resend = static fn () => Livewire::test(AccountPage::class, ['clinicId' => $clinicId])
        ->callAction('resendInvitation', data: ['agenda_color' => 'blue'])->assertHasNoErrors();

    $resend()->assertNotified('Convite criado, mas o e-mail não saiu. Use "Reenviar convite".');
    $this->invitations->works = true;
    $resend()->assertNotified('Convite enviado.');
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
            'Próxima fatura em 12/02/2027',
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

test('RN-BKO-023: the operator suspends the account with a reason, and reactivates it; both stay in the audit', function (): void {
    $clinic = AccountInput::create();
    OnBackofficeRole::enter();
    $page = static fn (): Testable => Livewire::test(AccountPage::class, ['clinicId' => $clinic->value]);
    $situation = fn (): array => array_slice($texts = ($this->texts)($page()), $from = (int) array_search('# Situação', $texts, true) + 1, (int) array_search('# Assinatura', $texts, true) - $from);

    $page()->assertActionVisible('suspend')->assertActionHidden('reactivate')
        ->callAction('suspend', data: ['reason' => ' '])
        ->assertHasErrors(['mountedActions.0.data.reason']);
    expect($situation())->toBe(['Em teste']);

    $page()->callAction('suspend', data: ['reason' => 'Pedido da clínica'])->assertHasNoErrors()->assertNotified('Conta suspensa.')
        ->assertActionHidden('suspend')->assertActionVisible('reactivate');
    expect($situation())->toBe(['Suspensa', 'Suspensa em 13/12/2026 07:00', 'Motivo: Pedido da clínica']);

    $page()->mountAction('reactivate')->assertMountedActionModalSee('Os usuários voltam a entrar.');
    $page()->callAction('reactivate', data: ['reason' => ''])->assertHasErrors(['mountedActions.0.data.reason']);
    $page()->callAction('reactivate', data: ['reason' => 'Pedido atendido'])->assertHasNoErrors()->assertNotified('Conta reativada.');
    expect($situation())->toBe(['Em teste']);

    $audit = DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('affected_clinic_id', $clinic->value)->whereIn('action', ['backoffice.account_suspended', 'backoffice.account_reactivated'])->orderBy('occurred_at')->orderByRaw('ctid')->get();
    expect($audit->map(static fn (stdClass $row): array => [$row->action, $row->reason])->all())->toBe([
        ['backoffice.account_suspended', 'Pedido da clínica'],
        ['backoffice.account_reactivated', 'Pedido atendido'],
    ]);
});

test('RN-ASS-066: the list and the page tell the grace, the days of delinquency and the suspension', function (): void {
    // The first cycle of the account starts on 12/02/2027: due on 17/02, grace until 27/02.
    $clinic = AccountInput::create();
    $this->clock->setTo('2027-02-12 12:00:00');
    InvoiceInput::issueDue();
    $row = static fn (): array => Livewire::test(AccountsPage::class)->instance()->getTableRecord($clinic->value);
    $shown = static fn (): array => array_intersect_key(OnBackofficeRole::run($row), array_flip(['situation', 'situation_color', 'overdue']));

    expect($shown())->toBe(['situation' => 'Ativa', 'situation_color' => 'success', 'overdue' => null]);
    $this->clock->setTo('2027-02-18 12:00:00');
    expect($shown())->toBe(['situation' => 'Ativa', 'situation_color' => 'warning', 'overdue' => 'Fatura vencida: carência até 27/02/2027']);
    $this->clock->setTo('2027-02-28 12:00:00');
    expect($shown())->toBe(['situation' => 'Inadimplente', 'situation_color' => 'danger', 'overdue' => 'Inadimplente há 1 dia, desde 28/02/2027']);
    $this->clock->setTo('2027-03-01 12:00:00');
    expect($shown()['overdue'])->toBe('Inadimplente há 2 dias, desde 28/02/2027');

    SituationInput::suspend($clinic);
    expect($shown()['situation'])->toBe('Suspensa');
    OnBackofficeRole::run(static fn () => Livewire::test(AccountPage::class, ['clinicId' => $clinic->value])
        ->mountAction('reactivate')->assertMountedActionModalSee('volta como inadimplente'));
});

test('RN-BKO-021: the situation comes right after the name of the clinic, in sight without scrolling', function (): void {
    OnBackofficeRole::enter();

    expect(array_slice(array_keys(Livewire::test(AccountsPage::class)->instance()->getTable()->getColumns()), 0, 3))->toBe(['trade_name', 'situation', 'document']);
});
