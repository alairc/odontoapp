<?php

declare(strict_types=1);

use OdontoApp\Backoffice\Application\Accounts\ListAccounts;
use OdontoApp\Backoffice\Application\Panel\PanelAccount;
use OdontoApp\Backoffice\Application\Panel\PanelNumbers;
use OdontoApp\Backoffice\Application\Panel\ViewPanel;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountInvoices;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSituationRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\ExpectedRevenue;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresPlatformRevenue;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Mail\BrokenMailServer;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Subscriptions\SignupInput;
use Tests\Support\Subscriptions\SituationInput;

/*
 * The panel (RN-BKO-030) and the filter by situation (RN-BKO-021) over the real
 * views. An account approved on 01/03/2027 has its trial until 30/04, the first
 * invoice on 01/05, due on 06/05, and the grace until 16/05.
 */

mutates(ViewPanel::class, ListAccounts::class, PostgresPlatformRevenue::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-03-01 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    $this->server = BrokenMailServer::install();
    $this->server->down = false;
    IdentityInput::mailer();
    app(OperatorRepository::class)->add(Operator::create(new Uuid(AsOperator::ID), new Email(Operators::EMAIL), new PersonName('Helena Prado'), new OperatorPasswordHash('$argon2id$provisoria'), $this->clock->now()));
    $this->accounts = 0;
    $this->account = function (string $name = 'Clínica Sorriso', ?Uuid $plan = null): Uuid {
        $n = ++$this->accounts;

        return AsOperator::run(static fn (): Uuid => AccountInput::create(
            AccountInput::contractor(['document' => ClinicInput::cnpj($n)]),
            AccountInput::profile(['tradeName' => $name]),
            AccountInput::titular(['email' => "titular{$n}@sorriso.example"]),
            $plan,
        ));
    };
    $this->panel = static fn (): PanelNumbers => AsOperator::run(static fn (): PanelNumbers => OnBackofficeRole::run(static fn (): PanelNumbers => app(ViewPanel::class)->handle()));
    $this->revenue = fn (): array => array_slice(get_object_vars(($this->panel)()->revenue), 1);
    $this->lines = static fn (array $accounts): array => array_map(static fn (PanelAccount $a): array => [$a->tradeName, $a->day->format('Y-m-d'), $a->days], $accounts);
    $this->billOn = function (string $day): void {
        $this->clock->setTo("{$day} 12:00:00");
        InvoiceInput::issueDue();
    };
    $this->listed = static fn (?string $situation, string $term = '', int $page = 1): array => array_column(
        AsOperator::run(static fn (): array => OnBackofficeRole::run(static fn (): array => app(ListAccounts::class)->handle($term, $page, $situation)->items)),
        'tradeName',
    );
});

test('RN-BKO-030: an empty platform shows zeros', function (): void {
    $panel = ($this->panel)();

    expect([$panel->signups->total, $panel->signups->late, $panel->trials, $panel->endingTrialsTotal, $panel->inGrace->total, $panel->delinquentTotal])->toBe([0, 0, 0, 0, 0, 0])
        ->and([$panel->endingTrials, $panel->inGrace->invoices, $panel->delinquent, $panel->accountNames])->toBe([[], [], [], []])
        ->and($panel->revenue)->toEqual(new ExpectedRevenue(new DateTimeImmutable('2027-03-01', new DateTimeZone('UTC')), 0, 0, 0));
});

test('RN-BKO-030: the panel counts the sign-ups in analysis, and the ones waiting for more than 20 days', function (): void {
    $plan = PlanInput::create();
    SignupInput::pending($this->server, $plan);
    $this->clock->setTo('2027-03-02 12:00:00');
    SignupInput::pending($this->server, $plan, ['document' => ClinicInput::OTHER_CNPJ, 'titular' => ['name' => 'Rafael Couto', 'email' => 'rafael@vivo.example', 'mobile' => '11987654322']]);
    // Not confirmed: not in analysis.
    SignupInput::request($plan, ['document' => ClinicInput::cnpj(50), 'titular' => ['name' => 'Juliana Prado', 'email' => 'juliana@vivo.example', 'mobile' => '11987654323']]);
    $queue = fn (): array => array_values(get_object_vars(($this->panel)()->signups));

    $this->clock->setTo('2027-03-22 11:59:59');
    expect($queue())->toBe([2, 0]);
    $this->clock->setTo('2027-03-22 12:00:00');
    expect($queue())->toBe([2, 1]);
});

test('RN-BKO-030: the trials that end within 7 days are listed, the nearest first', function (): void {
    ($this->account)('Odonto Primeira');
    $this->clock->setTo('2027-03-03 12:00:00');
    ($this->account)('Odonto Terceira');
    $this->clock->setTo('2027-02-28 12:00:00');
    ($this->account)('Odonto Segunda');

    // The trials end on 30/04, 02/05 and 29/04.
    $this->clock->setTo('2027-04-22 12:00:00');
    $panel = ($this->panel)();
    expect([$panel->trials, $panel->endingTrialsTotal, ($this->lines)($panel->endingTrials)])->toBe([3, 1, [['Odonto Segunda', '2027-04-29', 7]]]);

    $this->clock->setTo('2027-04-29 12:00:00');
    expect(($this->lines)(($this->panel)()->endingTrials))->toBe([['Odonto Segunda', '2027-04-29', 0], ['Odonto Primeira', '2027-04-30', 1], ['Odonto Terceira', '2027-05-02', 3]]);

    // 30/04 02:59 UTC is still 29/04 in Brasília; one minute later the trial is over.
    $this->clock->setTo('2027-04-30 02:59:00');
    expect(($this->panel)()->trials)->toBe(3);
    $this->clock->setTo('2027-04-30 03:00:00');
    expect(($this->panel)()->trials)->toBe(2);
});

test('RN-BKO-030: a suspended account is not in trial nor delinquent', function (): void {
    SituationInput::suspend(($this->account)());
    $this->clock->setTo('2027-04-29 12:00:00');
    $panel = ($this->panel)();

    expect([$panel->trials, $panel->endingTrials, $panel->delinquentTotal])->toBe([0, [], 0]);
});

test('RN-BKO-030: the invoices in grace and the blocked accounts, the most urgent first', function (): void {
    ($this->account)('Odonto Antiga');
    $this->clock->setTo('2027-03-03 12:00:00');
    ($this->account)('Odonto Nova');
    ($this->billOn)('2027-05-01');
    ($this->billOn)('2027-05-03');
    $grace = static fn (PanelNumbers $panel): array => array_map(static fn (InvoiceRecord $i): array => [$panel->accountNames[$i->clinicId->value], $i->dueOn->format('Y-m-d'), $i->state], $panel->inGrace->invoices);

    // Due on 06/05 and 08/05.
    $this->clock->setTo('2027-05-06 12:00:00');
    expect(($this->panel)()->inGrace->total)->toBe(0);
    $this->clock->setTo('2027-05-09 12:00:00');
    $panel = ($this->panel)();
    expect([$panel->inGrace->total, $grace($panel), $panel->delinquentTotal])->toBe([2, [['Odonto Antiga', '2027-05-06', 'in_grace'], ['Odonto Nova', '2027-05-08', 'in_grace']], 0]);

    $this->clock->setTo('2027-05-17 12:00:00');
    $panel = ($this->panel)();
    expect($grace($panel))->toBe([['Odonto Nova', '2027-05-08', 'in_grace']])
        ->and([$panel->delinquentTotal, ($this->lines)($panel->delinquent)])->toBe([1, [['Odonto Antiga', '2027-05-17', 1]]]);

    $this->clock->setTo('2027-05-20 12:00:00');
    expect(($this->lines)(($this->panel)()->delinquent))->toBe([['Odonto Antiga', '2027-05-17', 4], ['Odonto Nova', '2027-05-19', 2]]);
});

test('RN-BKO-030: the longest block comes first, whatever the age of the account', function (): void {
    $older = ($this->account)('Odonto Antiga');
    ($this->account)('Odonto Nova');
    AsOperator::run(static fn () => OnBackofficeRole::run(static fn () => app(AccountSubscriptions::class)->extendTrial($older, '2027-05-05', 'Negociação')));
    ($this->billOn)('2027-05-01');
    ($this->billOn)('2027-05-06');
    $this->clock->setTo('2027-05-25 12:00:00');

    expect(($this->lines)(($this->panel)()->delinquent))->toBe([['Odonto Nova', '2027-05-17', 9], ['Odonto Antiga', '2027-05-22', 4]]);
});

test('RN-BKO-030: each list has 10 lines at most, and the total counts them all', function (): void {
    for ($i = 1; $i <= 11; $i++) {
        ($this->account)(sprintf('Clínica %02d', $i));
    }

    $this->clock->setTo('2027-04-29 12:00:00');
    $panel = ($this->panel)();
    expect([$panel->endingTrialsTotal, count($panel->endingTrials)])->toBe([11, 10]);

    ($this->billOn)('2027-05-01');
    $this->clock->setTo('2027-05-10 12:00:00');
    $panel = ($this->panel)();
    expect([$panel->inGrace->total, count($panel->inGrace->invoices), count($panel->accountNames)])->toBe([11, 10, 10]);

    $this->clock->setTo('2027-05-20 12:00:00');
    $panel = ($this->panel)();
    expect([$panel->delinquentTotal, count($panel->delinquent), $panel->delinquent[9]->tradeName])->not->toContain('—')
        ->and([$panel->delinquentTotal, count($panel->delinquent)])->toBe([11, 10]);
});

test('RN-BKO-030: the expected revenue is what falls due in the month: paid, open and still to issue', function (): void {
    $first = ($this->account)();
    $this->clock->setTo('2027-03-21 12:00:00');
    // First cycle on 21/05, due on 26/05.
    ($this->account)('Odonto Nova', PlanInput::create(['name' => 'Clínica', 'priceCents' => 30000]));

    // In April nothing falls due: the invoice of 01/05 is due in May.
    $this->clock->setTo('2027-04-30 12:00:00');
    expect(($this->revenue)())->toBe(['paidCents' => 0, 'openCents' => 0, 'toIssueCents' => 0]);

    $this->clock->setTo('2027-05-01 12:00:00');
    expect(($this->revenue)())->toBe(['paidCents' => 0, 'openCents' => 0, 'toIssueCents' => 49990]);

    InvoiceInput::issueDue();
    $invoice = InvoiceInput::last($first);
    InvoiceInput::manage(static fn (AccountInvoices $i) => $i->grantDiscount($first, $invoice->invoiceId, 1990, 'Cortesia'));
    expect(($this->revenue)())->toBe(['paidCents' => 0, 'openCents' => 18000, 'toIssueCents' => 30000]);

    InvoiceInput::pay(InvoiceInput::last($first), '2027-05-01');
    $panel = ($this->panel)();
    expect(($this->revenue)())->toBe(['paidCents' => 18000, 'openCents' => 0, 'toIssueCents' => 30000])
        ->and([$panel->revenue->totalCents(), $panel->revenue->month->format('Y-m-d')])->toBe([48000, '2027-05-01']);
});

test('RN-BKO-030: cancelled invoices are out, and a blocked account has nothing to come', function (): void {
    $first = ($this->account)();
    $second = ($this->account)('Odonto Nova');
    ($this->billOn)('2027-05-01');
    InvoiceInput::manage(static fn (AccountInvoices $i) => $i->cancel($second, InvoiceInput::last($second)->invoiceId, 'Cortesia'));
    expect(($this->revenue)())->toBe(['paidCents' => 0, 'openCents' => 19990, 'toIssueCents' => 0]);

    // June: the first one is blocked since 17/05; only the second has an invoice to come.
    $this->clock->setTo('2027-06-01 12:00:00');
    expect(($this->revenue)())->toBe(['paidCents' => 0, 'openCents' => 0, 'toIssueCents' => 19990]);
    SituationInput::suspend($second);
    expect(($this->revenue)()['toIssueCents'])->toBe(0)
        ->and(SituationInput::of($first)->state)->toBe('delinquent');
});

test('RN-ASS-005: the invoices to come keep the old price until the day of the new one', function (): void {
    $plan = PlanInput::create(['priceCents' => 10000]);
    $clinic = ($this->account)('Clínica Sorriso', $plan);
    $this->clock->setTo('2027-04-10 12:00:00');
    PlanInput::manage(static fn ($plans) => $plans->update($plan, PlanInput::data(['priceCents' => 25000]), PlanInput::find($plan)->version));
    AsOperator::run(static fn () => OnBackofficeRole::run(static fn () => app(AccountSubscriptions::class)->moveToCurrentVersion($clinic)));

    // The new price starts on 10/05: the invoice of 01/05 has the old one, and that of 01/06 the new one.
    $this->clock->setTo('2027-05-01 02:00:00');
    expect(($this->revenue)()['toIssueCents'])->toBe(0);
    $this->clock->setTo('2027-05-01 04:00:00');
    expect(($this->revenue)()['toIssueCents'])->toBe(10000);
    ($this->billOn)('2027-05-01');
    InvoiceInput::pay(InvoiceInput::last($clinic), '2027-05-01');
    $this->clock->setTo('2027-06-01 12:00:00');
    expect(($this->revenue)()['toIssueCents'])->toBe(25000);
});

test('RN-BKO-021: the list filters by situation, together with the search and the pages', function (): void {
    ($this->account)('Odonto Antiga');
    ($this->billOn)('2027-05-01');
    $this->clock->setTo('2027-05-20 12:00:00');
    ($this->account)('Odonto Nova');
    SituationInput::suspend(($this->account)('Odonto Parada'));
    ClinicInput::register(ClinicInput::company(['document' => ClinicInput::cnpj(60), 'tradeName' => 'Sem Plano']));

    expect(($this->listed)(null))->toBe(['Odonto Antiga', 'Odonto Nova', 'Odonto Parada', 'Sem Plano'])
        ->and(($this->listed)(AccountSituationRecord::DELINQUENT))->toBe(['Odonto Antiga'])
        ->and(($this->listed)(AccountSituationRecord::TRIAL))->toBe(['Odonto Nova'])
        ->and(($this->listed)(AccountSituationRecord::SUSPENDED))->toBe(['Odonto Parada'])
        ->and(($this->listed)(AccountSituationRecord::ACTIVE))->toBe(['Sem Plano'])
        ->and(($this->listed)(AccountSituationRecord::TRIAL, 'antiga'))->toBe([])
        ->and(($this->listed)(AccountSituationRecord::TRIAL, 'nova'))->toBe(['Odonto Nova'])
        ->and(($this->listed)(AccountSituationRecord::TRIAL, 'titular2@'))->toBe(['Odonto Nova'])
        ->and(($this->listed)(AccountSituationRecord::DELINQUENT, 'titular2@'))->toBe([])
        ->and(($this->listed)(AccountSituationRecord::TRIAL, '', 2))->toBe([]);
});

test('T-099: without an operator the panel does not answer', function (): void {
    expect(Violated::error(static fn () => OnBackofficeRole::run(static fn () => app(ViewPanel::class)->handle()))->errorCode)->toBe('OPERATOR_REQUIRED');
});
