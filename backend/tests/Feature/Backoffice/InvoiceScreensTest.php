<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OdontoApp\Backoffice\Application\Invoices\CancelAccountInvoice;
use OdontoApp\Backoffice\Application\Invoices\ChangePaymentInstructions;
use OdontoApp\Backoffice\Application\Invoices\DiscountInvoice;
use OdontoApp\Backoffice\Application\Invoices\GetInvoice;
use OdontoApp\Backoffice\Application\Invoices\GetPaymentInstructions;
use OdontoApp\Backoffice\Application\Invoices\ListInvoices;
use OdontoApp\Backoffice\Application\Invoices\RecordInvoicePayment;
use OdontoApp\Backoffice\Application\Invoices\RegisterInvoiceFiscalNote;
use OdontoApp\Backoffice\Application\Invoices\ReverseInvoicePayment;
use OdontoApp\Backoffice\Application\Plans\ListOutdatedAccounts;
use OdontoApp\Backoffice\Application\Plans\MoveAccountsToCurrentVersion;
use OdontoApp\Backoffice\Application\Port\OperatorSession;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Invoices\InvoiceView;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicePage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicesPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Plans\PlanPage;
use OdontoApp\Shared\Application\Storage\FileStorage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\FiscalNoteData;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoicePaymentData;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\BackofficeHttp;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Storage\InMemoryFileStorage;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/* The screens of the invoices (RN-BKO-029, RN-ASS-052 to RN-ASS-057) and the move to a newer version (RN-ASS-005). */

mutates(
    InvoicesPage::class, InvoicePage::class, InvoiceView::class,
    ListInvoices::class, GetInvoice::class, RecordInvoicePayment::class, DiscountInvoice::class, CancelAccountInvoice::class, ReverseInvoicePayment::class,
    RegisterInvoiceFiscalNote::class, GetPaymentInstructions::class, ChangePaymentInstructions::class, ListOutdatedAccounts::class, MoveAccountsToCurrentVersion::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-05-01 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
    IdentityInput::mailer();
    $this->app->instance(FileStorage::class, $this->storage = new InMemoryFileStorage);
    $this->secret = BackofficeFlow::enrolled()['secret'];
    $this->freshCode = function (): string {
        $this->clock->advance('PT1M');

        return BackofficeFlow::code($this->secret);
    };
    $this->clinic = ClinicInput::register();
    $this->invoice = InvoiceInput::billedToday($this->clinic);
    $this->page = fn () => Livewire::test(InvoicePage::class, ['invoiceId' => $this->invoice->invoiceId->value]);
    $this->audit = static fn (): array => array_map(
        static fn (object $row): array => [$row->action, $row->ip, $row->affected_clinic_id, $row->reason, json_decode($row->metadata, true)],
        DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', 'like', 'backoffice.%invoice%')->orWhereIn('action', ['backoffice.fiscal_note_registered', 'backoffice.payment_instructions_changed', 'backoffice.account_version_changed'])
            ->orderBy('occurred_at')->orderByRaw('ctid')->get()->all(),
    );
    $this->id = $this->invoice->invoiceId->value;
    // Every heading ("# …") and text of the page, in order.
    $this->texts = static fn (Testable $page): array => array_values(array_filter(array_map(
        static fn (object $component): ?string => match (true) {
            $component instanceof Section => '# '.$component->getHeading(),
            $component instanceof Text => (string) $component->getContent(),
            default => null,
        },
        $page->instance()->getSchema('content')->getFlatComponents(),
    ), is_string(...)));
});

test('RN-BKO-029: the page of the invoice shows what was billed, to whom and until when', function (): void {
    OnBackofficeRole::enter();
    $billed = $this->invoice->billedTo;
    $address = $billed['address'];
    $page = ($this->page)();

    expect(($this->texts)($page))->toBe([
        '# Fatura', 'Aberta', 'Conta: '.app(GetInvoice::class)->handle($this->invoice->invoiceId)->accountName, 'Plano: Essencial, versão 1', 'Período: 01/05/2027 a 31/05/2027',
        'Emissão: 01/05/2027', 'Vencimento: 06/05/2027 · carência até 16/05/2027', 'Valor: R$ 199,90',
        '# Pagamento', 'Nenhum pagamento registrado.',
        '# Dados fiscais', "Razão social: {$billed['legalName']}", 'CPF/CNPJ: '.ClinicInput::CNPJ, "Inscrição municipal: {$billed['municipalRegistration']}", "E-mail para nota fiscal: {$billed['email']}",
        'Endereço fiscal: '.AccountView::address($address),
        '# Nota fiscal', 'Ainda não registrada.',
    ])->and($page->instance()->getBreadcrumbs())->toBe([InvoicesPage::getUrl() => 'Faturas', 0 => "Fatura nº {$this->invoice->number}"]);

    $page
        ->assertActionVisible('pay')->assertActionVisible('discount')->assertActionVisible('cancelInvoice')->assertActionVisible('fiscalNote')->assertActionHidden('reverse')
        ->assertActionHasUrl('account', AccountPage::getUrl(['clinicId' => $this->clinic->value]));
});

test('RN-ASS-053: the operator records the payment on the page, with every refusal under its field', function (): void {
    OnBackofficeRole::enter();

    ($this->page)()->callAction('pay', data: ['paid_on' => null, 'method' => null, 'amount' => 'cem'])
        ->assertHasErrors(['mountedActions.0.data.paid_on', 'mountedActions.0.data.method', 'mountedActions.0.data.amount']);
    ($this->page)()->callAction('pay', data: ['paid_on' => '2027-05-01', 'method' => 'pix', 'amount' => '199,00'])
        ->assertHasErrors(['mountedActions.0.data.amount']);
    ($this->page)()->mountAction('pay')->assertMountedActionModalSee('O valor recebido precisa ser o da fatura: R$ 199,90.');

    ($this->page)()->callAction('pay', data: ['paid_on' => '2027-04-30', 'method' => 'bank_transfer', 'amount' => '199,90', 'note' => 'TED'])
        ->assertHasNoErrors()
        ->assertNotified('Pagamento registrado.')
        ->assertSee('Paga')
        ->assertSee('Pago em 30/04/2027 · Transferência bancária · TED')
        ->assertActionHidden('pay')->assertActionHidden('discount')->assertActionHidden('cancelInvoice')->assertActionVisible('reverse');

    expect(($this->audit)())->toEqual([['backoffice.invoice_paid', BackofficeFlow::IP, $this->clinic->value, null, ['invoice_id' => $this->id, 'amount_cents' => 19990]]]);
});

test('RN-ASS-054: the operator gives a discount, with a reason', function (): void {
    OnBackofficeRole::enter();

    ($this->page)()->callAction('discount', data: ['discount' => '199,90', 'reason' => 'x'])->assertHasErrors(['mountedActions.0.data.discount']);
    ($this->page)()->callAction('discount', data: ['discount' => '50', 'reason' => ''])->assertHasErrors(['mountedActions.0.data.reason']);
    ($this->page)()->mountAction('discount')->assertMountedActionModalSee('Sobre o preço de R$ 199,90.');
    ($this->page)()->callAction('discount', data: ['discount' => '50', 'reason' => 'Negociação'])
        ->assertHasNoErrors()
        ->assertNotified('Desconto concedido.')
        ->assertSee('Valor: R$ 149,90')
        ->assertSee('Preço R$ 199,90 com desconto de R$ 50,00. Motivo: Negociação');

    expect(($this->audit)())->toEqual([['backoffice.invoice_discounted', BackofficeFlow::IP, $this->clinic->value, 'Negociação', ['invoice_id' => $this->id, 'discount_cents' => 5000]]]);
});

test('RN-BKO-016: cancelling asks for the reason and a new code', function (): void {
    OnBackofficeRole::enter();

    ($this->page)()->callAction('cancelInvoice', data: ['reason' => 'Cortesia', 'code' => '000000'])->assertHasErrors(['mountedActions.0.data.code']);
    ($this->page)()->callAction('cancelInvoice', data: ['reason' => '', 'code' => ($this->freshCode)()])->assertHasErrors(['mountedActions.0.data.reason']);
    ($this->page)()->callAction('cancelInvoice', data: ['reason' => 'Cortesia', 'code' => ($this->freshCode)()])
        ->assertHasNoErrors()
        ->assertNotified('Fatura cancelada.')
        ->assertSee('Cancelada em 01/05/2027. Motivo: Cortesia')
        ->assertActionHidden('pay')->assertActionHidden('fiscalNote')->assertActionHidden('reverse')->assertActionHidden('cancelInvoice');

    expect(($this->audit)())->toEqual([['backoffice.invoice_cancelled', BackofficeFlow::IP, $this->clinic->value, 'Cortesia', ['invoice_id' => $this->id]]]);
});

test('RN-ASS-054: before a reversal the operator reads what happens to the account (CA-ASS-021)', function (string $due, string $warning, string $state): void {
    InvoiceInput::pay($this->invoice, '2027-05-01');
    // The session of an operator lasts less than the grace: the due date moves instead of the clock.
    InvoiceInput::manage(fn () => InTenant::run($this->clinic, fn () => DB::table('subscriptions.invoices')->update(['issued_on' => '2027-04-01', 'due_on' => $due])));
    OnBackofficeRole::enter();

    ($this->page)()->mountAction('reverse')->assertMountedActionModalSee($warning);
    ($this->page)()->callAction('reverse', data: ['reason' => 'Pix devolvido', 'code' => '000000'])->assertHasErrors(['mountedActions.0.data.code']);
    ($this->page)()->callAction('reverse', data: ['reason' => 'Pix devolvido', 'code' => ($this->freshCode)()])
        ->assertHasNoErrors()
        ->assertNotified('Pagamento estornado.')
        ->assertSee($state)
        ->assertSee('R$ 199,90 pagos em 01/05/2027. Motivo: Pix devolvido')
        ->assertActionVisible('pay');

    expect(array_slice(($this->audit)(), -1))->toEqual([['backoffice.invoice_payment_reversed', BackofficeFlow::IP, $this->clinic->value, 'Pix devolvido', ['invoice_id' => $this->id]]]);
})->with([
    'in the grace' => ['2027-04-21', 'A fatura volta a ficar em aberto, com o vencimento original de 21/04/2027. A carência vai até 01/05/2027.', 'Vencida, em carência'],
    'after the grace' => ['2027-04-20', 'Atenção: a carência desta fatura terminou em 30/04/2027. Ao estornar, a conta volta a ficar inadimplente na hora.', 'Inadimplente'],
]);

test('RN-ASS-057: the operator records the fiscal note with the PDF and the XML', function (): void {
    OnBackofficeRole::enter();

    ($this->page)()->callAction('fiscalNote', data: ['number' => '', 'issued_on' => null, 'pdf' => UploadedFile::fake()->createWithContent('nota.pdf', 'PK')])
        ->assertHasErrors(['mountedActions.0.data.number', 'mountedActions.0.data.issued_on', 'mountedActions.0.data.pdf']);
    ($this->page)()->callAction('fiscalNote', data: [
        'number' => '2027001', 'issued_on' => '2027-05-01',
        'pdf' => UploadedFile::fake()->createWithContent('nota.pdf', InvoiceInput::PDF),
    ])
        ->assertHasNoErrors()
        ->assertNotified('Nota fiscal registrada.')
        ->assertSee('Nº 2027001, de 01/05/2027 · PDF: anexado · XML: falta');
    ($this->page)()->callAction('fiscalNote', data: ['xml' => UploadedFile::fake()->createWithContent('nota.xml', InvoiceInput::XML)])
        ->assertHasNoErrors()
        ->assertSee('Nº 2027001, de 01/05/2027 · PDF: anexado · XML: anexado');

    expect(array_column($this->storage->objects, 'bytes'))->toBe([InvoiceInput::PDF, InvoiceInput::XML])
        ->and(($this->audit)()[0])->toEqual(['backoffice.fiscal_note_registered', BackofficeFlow::IP, $this->clinic->value, null, ['invoice_id' => $this->id, 'note_number' => '2027001']]);
});

test('RN-BKO-029: the list shows the invoices of every account, by state', function (): void {
    $other = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ, 'tradeName' => 'Odonto Vivo']));
    InvoiceInput::billedToday($other);
    InvoiceInput::pay($this->invoice, '2027-05-01');
    InvoiceInput::withFiscalNote($this->invoice, '2027-05-01');
    OnBackofficeRole::enter();
    $name = app(ListInvoices::class)->handle($this->clinic, null, 0)->accountNames[$this->clinic->value];

    Livewire::test(InvoicesPage::class)
        ->assertSee($name)->assertSee('Odonto Vivo')
        ->assertSee('Essencial')->assertSee('01/05/2027 a 31/05/2027')->assertSee('R$ 199,90')->assertSee('06/05/2027')->assertSee('2027001')
        ->assertActionHidden('all')
        ->filterTable('state', 'paid')
        ->assertSee($name)->assertDontSee('Odonto Vivo')
        ->filterTable('state', 'delinquent')
        ->assertSee('Nenhuma fatura encontrada');

    Livewire::withQueryParams(['conta' => $other->value])->test(InvoicesPage::class)
        ->assertSee('Faturas da conta')->assertSee('Odonto Vivo')->assertDontSee($name)->assertActionVisible('all');
    Livewire::test(AccountPage::class, ['clinicId' => $other->value])
        ->assertActionHasUrl('invoices', InvoicesPage::getUrl(['conta' => $other->value]))
        ->assertSee('Próxima fatura em 01/06/2027')
        ->assertDontSee('as faturas saem com o preço anterior');
});

test('RN-ASS-051: an invoice of an individual, with discount, payment, reversal and note, tells its whole history', function (): void {
    $rui = AccountInput::create(AccountInput::contractor(['type' => 'individual', 'document' => ClinicInput::CPF, 'legalName' => 'Rui Almeida', 'municipalRegistration' => null]), AccountInput::profile(['tradeName' => 'Consultório Rui']), AccountInput::titular(['email' => 'rui@almeida.example']), PlanInput::create(['name' => 'Solo', 'priceCents' => 100000]));
    InvoiceInput::manage(fn () => InTenant::run($rui, fn () => DB::table('subscriptions.subscriptions')->update(['trial_ends_on' => '2027-04-30', 'first_cycle_on' => '2027-05-01', 'next_cycle_on' => '2027-05-01'])));
    InvoiceInput::issueDue();
    $invoice = InvoiceInput::last($rui);
    InvoiceInput::manage(function (AccountInvoices $i) use ($rui, $invoice): void {
        $i->grantDiscount($rui, $invoice->invoiceId, 12345, 'Negociação');
        $i->recordPayment($rui, $invoice->invoiceId, new InvoicePaymentData('2027-04-30', 'pix', 87655));
        $i->reversePayment($rui, $invoice->invoiceId, 'Pix devolvido');
        $i->recordPayment($rui, $invoice->invoiceId, new InvoicePaymentData('2027-05-01', 'boleto', 87655));
    });
    InvoiceInput::withFiscalNote($invoice, '2027-05-01');
    OnBackofficeRole::enter();

    expect(($this->texts)(Livewire::test(InvoicePage::class, ['invoiceId' => $invoice->invoiceId->value])))->toBe([
        '# Fatura', 'Paga', 'Conta: Consultório Rui', 'Plano: Solo, versão 1', 'Período: 01/05/2027 a 31/05/2027', 'Emissão: 01/05/2027', 'Vencimento: 06/05/2027 · carência até 16/05/2027',
        'Valor: R$ 876,55', 'Preço R$ 1.000,00 com desconto de R$ 123,45. Motivo: Negociação',
        '# Pagamento', 'Pago em 01/05/2027 · Boleto', 'Estornado em '.AccountView::dateTime($this->clock->now()).': R$ 876,55 pagos em 30/04/2027. Motivo: Pix devolvido',
        '# Dados fiscais', 'Nome completo: Rui Almeida', 'CPF/CNPJ: '.ClinicInput::CPF, 'Inscrição municipal: —', 'E-mail para nota fiscal: financeiro@sorriso.example',
        'Endereço fiscal: '.AccountView::address($invoice->billedTo['address']),
        '# Nota fiscal', 'Nº 2027001, de 01/05/2027 · PDF: anexado · XML: anexado',
    ]);
});

test('RN-BKO-029: each column of the list, and the names of the states and ways of payment', function (): void {
    OnBackofficeRole::enter();
    $list = Livewire::test(InvoicesPage::class);
    $row = [
        'number' => (string) $this->invoice->number, 'account' => app(GetInvoice::class)->handle($this->invoice->invoiceId)->accountName, 'period' => '01/05/2027 a 31/05/2027',
        'amount' => 'R$ 199,90', 'due_on' => '06/05/2027', 'state' => 'open', 'fiscal_note' => '—',
    ];

    foreach ($row as $column => $value) {
        $list->assertTableColumnStateSet($column, $value, $this->id);
    }

    expect(array_map(InvoiceView::state(...), ['open', 'in_grace', 'delinquent', 'paid', 'cancelled', 'outro']))->toBe(['Aberta', 'Vencida, em carência', 'Inadimplente', 'Paga', 'Cancelada', 'outro'])
        ->and(array_map(InvoiceView::color(...), ['open', 'in_grace', 'delinquent', 'paid', 'cancelled']))->toBe(['info', 'warning', 'danger', 'success', 'gray'])
        ->and(array_map(InvoiceView::method(...), ['pix', 'bank_transfer', 'boleto', 'card', 'cash', 'other', 'outro', null]))->toBe(['PIX', 'Transferência bancária', 'Boleto', 'Cartão', 'Dinheiro', 'Outra', 'outro', ''])
        ->and($list->instance()->getTitle())->toBe('Faturas');
});

test('RN-ASS-052: the operator edits the instructions of payment', function (): void {
    OnBackofficeRole::enter();

    Livewire::test(InvoicesPage::class)->callAction('instructions', data: ['instructions' => ' '])->assertHasErrors(['mountedActions.0.data.instructions']);
    Livewire::test(InvoicesPage::class)->callAction('instructions', data: ['instructions' => 'PIX: financeiro@odontoapp.example'])
        ->assertHasNoErrors()->assertNotified('Instruções salvas.');
    Livewire::test(InvoicesPage::class)->mountAction('instructions')->assertActionDataSet(['instructions' => 'PIX: financeiro@odontoapp.example']);

    expect(app(GetPaymentInstructions::class)->handle())->toBe('PIX: financeiro@odontoapp.example')
        ->and(($this->audit)())->toEqual([['backoffice.payment_instructions_changed', BackofficeFlow::IP, null, null, []]]);
});

test('RN-ASS-005: the operator chooses the accounts that go to the current version of a plan', function (): void {
    $plan = PlanInput::create(['name' => 'Clínica']);
    $second = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ, 'tradeName' => 'Odonto Vivo']));
    $chosen = AccountInput::create(AccountInput::contractor(['type' => 'individual', 'document' => ClinicInput::CPF, 'legalName' => 'Rui Almeida', 'municipalRegistration' => null]), AccountInput::profile(['tradeName' => 'Consultório Rui']), AccountInput::titular(['email' => 'rui@almeida.example']), $plan);
    OnBackofficeRole::run(fn () => app(AccountSubscriptions::class)->start($second, $plan, $this->clock->now()));
    OnBackofficeRole::enter();
    $page = fn () => Livewire::test(PlanPage::class, ['planId' => $plan->value]);
    $page()->assertActionHidden('moveAccounts');
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($plan, PlanInput::data(['name' => 'Clínica', 'priceCents' => 24990]), 1));

    $page()->callAction('moveAccounts', data: ['accounts' => []])->assertHasErrors(['mountedActions.0.data.accounts']);
    $page()->mountAction('moveAccounts')->assertMountedActionModalSee(['Odonto Vivo', 'Consultório Rui']);
    $page()->callAction('moveAccounts', data: ['accounts' => [$chosen->value]])
        ->assertHasNoErrors()
        ->assertNotified('1 conta passou para a versão atual.')
        ->assertActionVisible('moveAccounts');

    expect(app(ListOutdatedAccounts::class)->handle($plan))->toBe([$second->value => 'Odonto Vivo'])
        ->and(app(MoveAccountsToCurrentVersion::class)->handle($plan, [$chosen->value], AccountInput::IP))->toBe(0)
        ->and(($this->audit)())->toEqual([['backoffice.account_version_changed', BackofficeFlow::IP, $chosen->value, null, ['plan_id' => $plan->value]]]);
    Livewire::test(AccountPage::class, ['clinicId' => $chosen->value])
        ->assertSee('Plano: Clínica, versão 2')
        ->assertSee('Preço: R$ 249,90 por mês')
        ->assertSee('Até 30/05/2027, as faturas saem com o preço anterior: R$ 199,90 por mês');
    $page()->callAction('moveAccounts', data: ['accounts' => [$second->value]])->assertActionHidden('moveAccounts');
});

test('RN-BKO-029: the invoice pages answer over HTTP behind the login, on the backoffice role', function (): void {
    $session = BackofficeHttp::handOverSession();
    $get = fn (string $path) => $this->withCookie(BackofficeHttp::COOKIE, $session)->get(BackofficeHttp::URL.$path);

    $get('/faturas')->assertOk()->assertSee('Instruções de pagamento');
    $get('/faturas?conta='.$this->clinic->value)->assertOk()->assertSee('Faturas da conta');
    $get('/faturas?conta=nao-e-um-id')->assertNotFound();
    $get('/faturas/'.$this->id)->assertOk()->assertSee('Dados fiscais');
    $get('/faturas/01936a00-0000-7000-8000-0000000000ff')->assertNotFound();
    $get('/faturas/nao-e-um-id')->assertNotFound();
});

test('RN-BKO-001: without a login the invoice pages send to the login', function (string $path): void {
    BackofficeHttp::handOverSession();

    $this->get(BackofficeHttp::URL.$path)->assertRedirect();
})->with(['/faturas', '/faturas/01936a00-0000-7000-8000-0000000000ff']);

test('T-099: without an operator in the session no invoice use case runs', function (): void {
    app(OperatorSession::class)->end();
    $id = $this->invoice->invoiceId;
    $calls = [
        fn () => app(ListInvoices::class)->handle(null, null, 1),
        fn () => app(GetInvoice::class)->handle($id),
        fn () => app(RecordInvoicePayment::class)->handle($this->clinic, $id, new InvoicePaymentData('2027-05-01', 'pix', 19990), AccountInput::IP),
        fn () => app(DiscountInvoice::class)->handle($this->clinic, $id, 100, 'x', AccountInput::IP),
        fn () => app(CancelAccountInvoice::class)->handle($this->clinic, $id, 'x', AccountInput::IP),
        fn () => app(ReverseInvoicePayment::class)->handle($this->clinic, $id, 'x', AccountInput::IP),
        fn () => app(RegisterInvoiceFiscalNote::class)->handle($this->clinic, $id, new FiscalNoteData('1', '2027-05-01'), AccountInput::IP),
        fn () => app(GetPaymentInstructions::class)->handle(),
        fn () => app(ChangePaymentInstructions::class)->handle('x', AccountInput::IP),
        fn () => app(ListOutdatedAccounts::class)->handle($id),
        fn () => app(MoveAccountsToCurrentVersion::class)->handle($id, [], AccountInput::IP),
    ];

    foreach ($calls as $call) {
        expect(Violated::error(fn () => OnBackofficeRole::run($call))->errorCode)->toBe('OPERATOR_REQUIRED');
    }
});
