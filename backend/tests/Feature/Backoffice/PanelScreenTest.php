<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use OdontoApp\Backoffice\Interfaces\Filament\Accounts\AccountView;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Accounts\AccountsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Home;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicePage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Invoices\InvoicesPage;
use OdontoApp\Backoffice\Interfaces\Filament\Pages\Signups\SignupsPage;
use OdontoApp\Backoffice\Interfaces\Filament\Panel\PanelView;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Subscriptions\Contracts\Accounts\SignupQueue;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\BackofficeFlow;
use Tests\Support\Backoffice\BackofficeHttp;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\SituationInput;

/*
 * The panel on the screen (RN-BKO-030), and the use and the filter of the list
 * of accounts (RN-BKO-021). An account of 13/12/2026 has its trial until
 * 11/02/2027, the first invoice on 12/02, due on 17/02, and the grace until 27/02.
 */

mutates(Home::class, PanelView::class, AccountsPage::class, AccountView::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock(Operators::NOW, 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    Filament::setCurrentPanel(Filament::getPanel('backoffice'));
    IdentityInput::mailer();
    BackofficeFlow::enrolled();
    $this->home = static fn () => OnBackofficeRole::run(static fn () => Livewire::test(Home::class));
    $this->html = static fn ($page): string => html_entity_decode($page->html());
});

test('RN-BKO-030: a quiet platform says so in every number and list', function (): void {
    ($this->home)()->assertSeeInOrder([
        'Olá, '.BackofficeFlow::NAME,
        'Cadastros em análise', '0', 'Nenhum esperando há mais de 20 dias',
        'Contas em teste', '0', 'Nenhuma termina em 7 dias',
        'Faturas em carência', '0', 'Contas inadimplentes', '0',
        'Receita prevista de dezembro', 'R$ 0,00', 'Pago R$ 0,00 · em aberto R$ 0,00 · a emitir R$ 0,00',
        'Testes que terminam em até 7 dias', 'Nenhum teste termina nos próximos dias.', 'Nenhuma fatura em carência.', 'Nenhuma conta inadimplente.',
        'Códigos de recuperação ainda não usados: 10.',
    ]);
});

test('RN-BKO-030: each number leads to its list', function (): void {
    $html = ($this->html)(($this->home)());

    expect($html)->toContain('href="'.SignupsPage::getUrl().'"')
        ->toContain('href="'.AccountsPage::getUrl(['situacao' => 'trial']).'"')
        ->toContain('href="'.AccountsPage::getUrl(['situacao' => 'delinquent']).'"')
        ->toContain('href="'.InvoicesPage::getUrl(['situacao' => 'in_grace']).'"');
});

test('RN-BKO-030: the panel tells which trials end, which invoice is in grace and who is blocked, with links', function (): void {
    $clinic = AccountInput::create();
    $account = AccountPage::getUrl(['clinicId' => $clinic->value]);

    foreach (['2027-02-08' => 'termina em 3 dias, em 11/02/2027', '2027-02-10' => 'termina amanhã', '2027-02-11' => 'termina hoje'] as $day => $text) {
        $this->clock->setTo("{$day} 12:00:00");
        expect(($this->html)(($this->home)()->assertSee("Clínica Sorriso · {$text}")->assertSee('1 termina em até 7 dias')))->toContain($account);
    }

    $this->clock->setTo('2027-02-12 12:00:00');
    InvoiceInput::issueDue();
    $invoice = InvoiceInput::last($clinic);
    $this->clock->setTo('2027-02-18 12:00:00');
    $page = ($this->home)()
        ->assertSee("Clínica Sorriso · fatura nº {$invoice->number} · R$ 199,90 · venceu em 17/02/2027, carência até 27/02/2027")
        ->assertSee('Receita prevista de fevereiro')
        ->assertSee('Pago R$ 0,00 · em aberto R$ 199,90 · a emitir R$ 0,00');
    expect(($this->html)($page))->toContain(InvoicePage::getUrl(['invoiceId' => $invoice->invoiceId->value]));

    $this->clock->setTo('2027-02-28 12:00:00');
    ($this->home)()->assertSee('Clínica Sorriso · bloqueada há 1 dia, desde 28/02/2027')->assertSee('Nenhuma fatura em carência.');
    $this->clock->setTo('2027-03-01 12:00:00');
    ($this->home)()->assertSee('bloqueada há 2 dias, desde 28/02/2027')->assertDontSee('E mais');
});

test('RN-BKO-030: more than 10 lines end with how many are left', function (): void {
    for ($i = 1; $i <= 12; $i++) {
        AccountInput::create(AccountInput::contractor(['document' => ClinicInput::cnpj($i)]), AccountInput::profile(['tradeName' => sprintf('Clínica %02d', $i)]), AccountInput::titular(['email' => "titular{$i}@sorriso.example"]));
    }

    $this->clock->setTo('2027-02-10 12:00:00');
    ($this->home)()->assertSee('12 terminam em até 7 dias')->assertSee('E mais 2.');

    $this->clock->setTo('2027-02-12 12:00:00');
    InvoiceInput::issueDue();
    $this->clock->setTo('2027-02-18 12:00:00');
    ($this->home)()->assertSee('E mais 2.');
});

test('RN-BKO-030: a number gets a colour only when something waits', function (): void {
    $colors = fn (): array => OnBackofficeRole::run(fn (): array => array_values(array_map(
        static fn (Stat $stat): mixed => $stat->getColor(),
        array_filter(($this->home)()->instance()->getSchema('content')->getFlatComponents(), static fn (object $component): bool => $component instanceof Stat),
    )));
    expect(array_slice($colors(), 0, 4))->toBe(['gray', 'gray', 'gray', 'gray']);

    AccountInput::create();
    expect($colors()[1])->toBe('gray');
    $this->clock->setTo('2027-02-10 12:00:00');
    expect($colors()[1])->toBe('warning');
    $this->clock->setTo('2027-02-12 12:00:00');
    InvoiceInput::issueDue();
    $this->clock->setTo('2027-02-18 12:00:00');
    expect(array_slice($colors(), 0, 4))->toBe(['gray', 'gray', 'warning', 'gray']);
    $this->clock->setTo('2027-02-28 12:00:00');
    expect(array_slice($colors(), 0, 4))->toBe(['gray', 'gray', 'gray', 'danger']);
});

test('RN-BKO-030: the words of the panel', function (): void {
    expect(PanelView::lateSignups(new SignupQueue(5, 2)))->toBe('2 esperando há mais de 20 dias')
        ->and([PanelView::alert(0, 'danger'), PanelView::alert(1, 'danger')])->toBe(['gray', 'danger'])
        ->and(array_map(static fn (int $month): string => PanelView::month(new DateTimeImmutable("2027-{$month}-01")), range(1, 12)))
        ->toBe(['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'])
        ->and(PanelView::money(123456))->toBe('R$ 1.234,56');
});

test('RN-BKO-021: the storage shows in the unit that fits, with one decimal', function (int $bytes, string $shown): void {
    expect(AccountView::storage($bytes))->toBe($shown);
})->with([[0, '0 B'], [1023, '1.023 B'], [1024, '1 KB'], [1536, '1,5 KB'], [5 * 1024 ** 2, '5 MB'], [5_368_709_120, '5 GB'], [2048 * 1024 ** 3, '2.048 GB']]);

test('RN-BKO-021: the list and the page show the use of the last count; before it, a dash', function (): void {
    $clinic = AccountInput::create();
    $row = static fn (): array => array_intersect_key(
        OnBackofficeRole::run(static fn (): array => Livewire::test(AccountsPage::class)->instance()->getTableRecord($clinic->value)),
        array_flip(['patients', 'appointments', 'storage', 'counted_at']),
    );
    $page = static fn () => OnBackofficeRole::run(static fn () => Livewire::test(AccountPage::class, ['clinicId' => $clinic->value]));

    expect($row())->toBe(['patients' => '—', 'appointments' => '—', 'storage' => '—', 'counted_at' => null]);
    $page()->assertSee('Ainda não contado. A contagem roda uma vez por dia, de madrugada.');

    AppointmentInput::patient($clinic);
    Artisan::call('subscriptions:count-usage');

    expect($row())->toBe(['patients' => '1', 'appointments' => '0', 'storage' => '0 B', 'counted_at' => 'Contado em 13/12/2026']);
    $page()->assertSeeInOrder(['Pacientes: 1', 'Agendamentos no mês: 0', 'Armazenamento de exames: 0 B', 'Contado em 13/12/2026 07:00']);
});

test('RN-BKO-021: the operator filters the list by situation, and the link of the panel opens it filtered', function (): void {
    AccountInput::create();
    $suspended = AccountInput::create(AccountInput::contractor(['document' => ClinicInput::OTHER_CNPJ, 'legalName' => 'Odonto Parada Ltda.']), AccountInput::profile(['tradeName' => 'Odonto Parada']), AccountInput::titular(['email' => 'outra@sorriso.example']));
    SituationInput::suspend($suspended);
    OnBackofficeRole::enter();

    Livewire::test(AccountsPage::class)->assertSee('Clínica Sorriso')->assertSee('Odonto Parada')
        ->filterTable('situation', 'suspended')->assertDontSee('Clínica Sorriso')->assertSee('Odonto Parada')
        ->filterTable('situation', 'trial')->assertSee('Clínica Sorriso')->assertDontSee('Odonto Parada');
    Livewire::withQueryParams(['situacao' => 'suspended'])->test(AccountsPage::class)->assertSee('Odonto Parada')->assertDontSee('Clínica Sorriso');
    Livewire::withQueryParams(['situacao' => 'qualquer'])->test(AccountsPage::class)->assertSee('Odonto Parada')->assertSee('Clínica Sorriso');
});

test('RN-BKO-029: the link of the panel opens the invoices in grace only', function (): void {
    $clinic = AccountInput::create();
    $this->clock->setTo('2027-02-12 12:00:00');
    InvoiceInput::issueDue();
    $number = (string) InvoiceInput::last($clinic)->number;
    $listed = static fn (): array => OnBackofficeRole::run(static fn (): array => array_column(Livewire::withQueryParams(['situacao' => 'in_grace'])->test(InvoicesPage::class)->instance()->getTableRecords()->items(), 'number'));

    expect($listed())->toBe([]);
    $this->clock->setTo('2027-02-18 12:00:00');
    expect($listed())->toBe([$number]);
});

test('RN-BKO-030: the panel answers over HTTP behind the login, on the backoffice role', function (): void {
    $this->withCookie(BackofficeHttp::COOKIE, BackofficeHttp::handOverSession())->get(BackofficeHttp::URL.'/')->assertOk()->assertSee('Receita prevista de dezembro');
});
