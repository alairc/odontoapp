<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Receivables\Application\Accounts\HideRemovedPatientAccounts;
use OdontoApp\Receivables\Application\Accounts\ListAccounts;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresAccountsList;
use OdontoApp\Receivables\Interfaces\Http\Requests\AccountListRequest;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresPlanItemSearch;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The list of plans and accounts to receive (RN-FIN-023, D-052, TP-3b), on
 * Clínica Sorriso Vivo. Three plans, approved on 2026-12-24 (São Paulo):
 * 2026-001, Mariana Lopes, cleaning by Maria Teles, Particular, R$ 300,00 in
 * 3 by PIX from 12-24; 2026-002, Juliana Prado, resin by Rui Almeida,
 * Particular, R$ 150,00 paid as a down payment; 2026-003, Mariana Lopes,
 * cleaning on the Odonto Saúde insurance, R$ 200,00 in 2 from 2027-01-10.
 */

mutates(ListAccounts::class, PostgresAccountsList::class, AccountListRequest::class, PostgresPlanItemSearch::class, HideRemovedPatientAccounts::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->juliana = AppointmentInput::patient($this->clinic, 'Juliana Prado');

    $this->particular = CatalogInput::particular($this->clinic);
    $this->odonto = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    $group = CatalogInput::group($this->clinic, 'Dentística');
    $limpeza = CatalogInput::procedure($this->clinic, $group, 'Profilaxia e limpeza');
    $resina = CatalogInput::procedure($this->clinic, $group, 'Restauração em resina');
    CatalogInput::price($this->clinic, $this->particular, $limpeza, 30000);
    CatalogInput::price($this->clinic, $this->particular, $resina, 15000);
    CatalogInput::price($this->clinic, $this->odonto, $limpeza, 20000);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $approve = function (Uuid $patient, array $plan, array $approval): string {
        $created = $this->postJson("/api/v1/patients/{$patient->value}/treatment-plans", $plan)->assertCreated()->json('data');
        $this->postJson("/api/v1/treatment-plans/{$created['id']}/approval", ['version' => $created['version'], 'payment_method' => 'pix', ...$approval])->assertOk();
        app(OutboxRelay::class)->relay(100);

        return $created['id'];
    };
    $this->a = $approve($this->mariana, ['items' => [['procedure_id' => $limpeza->value]]], ['installments_count' => 3]);
    $this->b = $approve($this->juliana, ['items' => [['procedure_id' => $resina->value]], 'responsible_id' => $this->rui->value], ['installments_count' => 1, 'down_payment' => true, 'payment_method' => 'cash']);
    $this->c = $approve($this->mariana, ['items' => [['procedure_id' => $limpeza->value]], 'price_table_id' => $this->odonto->value], ['installments_count' => 2, 'first_due_date' => '2027-01-10']);

    $this->list = fn (array $query = []): TestResponse => $this->getJson('/api/v1/plan-accounts?'.http_build_query($query));
    $this->numbers = fn (array $query = []): array => array_column(($this->list)($query)->assertOk()->json('data'), 'number');
    $this->pay = function (string $plan, int $number, int $cents, string $on): void {
        $installment = $this->getJson("/api/v1/treatment-plans/{$plan}/installments")->json("data.installments.{$number}.id");
        $this->postJson("/api/v1/treatment-plans/{$plan}/installments/{$installment}/payments", ['paid_on' => $on, 'payment_method' => 'pix', 'amount_cents' => $cents])->assertCreated();
    };
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
});

test('RN-FIN-023: the list shows every account with patient, responsible, table and amounts, the latest first, with the situation cards and the totals', function (): void {
    $response = ($this->list)()->assertOk();

    expect(array_column($response->json('data'), 'number'))->toBe(['2026-003', '2026-002', '2026-001'])
        ->and($response->json('data.2'))->toEqual([
            'plan_id' => $this->a,
            'number' => '2026-001',
            'patient' => ['id' => $this->mariana->value, 'name' => 'Mariana Lopes'],
            'responsible' => ['id' => $this->maria->value, 'name' => 'Maria Teles'],
            'price_table' => ['id' => $this->particular->value, 'name' => 'Particular'],
            'approved_on' => '2026-12-24',
            'total_cents' => 30000,
            'paid_cents' => 0,
            'open_cents' => 30000,
            'overdue_cents' => 0,
            'overdue_installments' => 0,
            'due_cents' => null,
            'received_cents' => null,
            'settled' => false,
            'settled_on' => null,
            'overdue' => false,
            'next_due_date' => '2026-12-24',
            'installments_count' => 3,
            'paid_installments' => 0,
        ])
        ->and($response->json('data.1'))->toMatchArray([
            'responsible' => ['id' => $this->rui->value, 'name' => 'Rui Almeida'],
            'paid_cents' => 15000,
            'open_cents' => 0,
            'settled' => true,
            'settled_on' => '2026-12-24',
            'next_due_date' => null,
            'paid_installments' => 1,
        ])
        ->and($response->json('data.0.price_table'))->toBe(['id' => $this->odonto->value, 'name' => 'Odonto Saúde'])
        ->and($response->json('counts'))->toBe(['all' => 3, 'open' => 2, 'settled' => 1, 'overdue' => 0])
        ->and($response->json('totals'))->toBe(['count' => 3, 'total_cents' => 65000, 'paid_cents' => 15000, 'open_cents' => 50000, 'overdue_cents' => 0, 'due_cents' => null, 'received_cents' => null])
        ->and($response->json('meta'))->toBe(['page' => 1, 'per_page' => 25, 'pages' => 1]);
});

test('RN-FIN-023: the situation filters the rows and the totals, while the cards count what passes the other filters (RN-FIN-020, RN-FIN-021)', function (): void {
    $this->clock->setTo('2026-12-26 10:00:00');
    ($this->pay)($this->a, 0, 4000, '2026-12-26');

    $overdue = ($this->list)(['status' => 'overdue'])->assertOk();
    expect(array_column($overdue->json('data'), 'number'))->toBe(['2026-001'])
        ->and($overdue->json('data.0'))->toMatchArray(['overdue' => true, 'overdue_cents' => 6000, 'paid_cents' => 4000, 'open_cents' => 26000, 'next_due_date' => '2026-12-24'])
        ->and($overdue->json('counts'))->toBe(['all' => 3, 'open' => 2, 'settled' => 1, 'overdue' => 1])
        ->and($overdue->json('totals'))->toBe(['count' => 1, 'total_cents' => 30000, 'paid_cents' => 4000, 'open_cents' => 26000, 'overdue_cents' => 6000, 'due_cents' => null, 'received_cents' => null])
        ->and(($this->numbers)(['status' => 'open']))->toBe(['2026-003', '2026-001'])
        ->and(($this->numbers)(['status' => 'settled']))->toBe(['2026-002'])
        ->and(($this->list)(['status' => 'settled', 'patient_id' => $this->mariana->value])->json('counts'))->toBe(['all' => 2, 'open' => 2, 'settled' => 0, 'overdue' => 1]);
});

test('RN-FIN-023: a period of due dates keeps the accounts with an installment still to pay due in it; either end may be open', function (): void {
    expect(($this->numbers)(['period' => 'due', 'from' => '2027-01-01', 'to' => '2027-01-31']))->toBe(['2026-003', '2026-001'])
        ->and(($this->numbers)(['period' => 'due', 'from' => '2027-02-01']))->toBe(['2026-003', '2026-001'])
        ->and(($this->numbers)(['period' => 'due', 'from' => '2027-02-25']))->toBe([])
        ->and(($this->numbers)(['to' => '2026-12-24']))->toBe(['2026-001'])
        ->and(($this->numbers)(['from' => '2027-02-25']))->toBe([])
        ->and(($this->numbers)(['period' => 'due', 'from' => '2027-01-10', 'to' => '2027-01-10']))->toBe(['2026-003'])
        ->and(($this->list)(['period' => 'due', 'from' => '2027-01-01'])->json('totals.received_cents'))->toBeNull();
});

test('RN-FIN-023: a period of due dates brings what is still to pay of the installments due in it, in each account and in the total', function (): void {
    $this->clock->setTo('2027-01-15 10:00:00');
    ($this->pay)($this->a, 1, 2500, '2027-01-12');

    $january = ($this->list)(['period' => 'due', 'from' => '2027-01-10', 'to' => '2027-01-24'])->assertOk();
    expect(array_column($january->json('data'), 'due_cents', 'number'))->toBe(['2026-003' => 10000, '2026-001' => 7500])
        ->and($january->json('totals.due_cents'))->toBe(17500)
        ->and(array_column(($this->list)(['to' => '2026-12-24'])->json('data'), 'due_cents', 'number'))->toBe(['2026-001' => 10000])
        ->and(($this->list)(['from' => '2027-01-24'])->json('totals.due_cents'))->toBe(27500)
        ->and(($this->list)(['from' => '2027-01-25'])->json('totals.due_cents'))->toBe(20000)
        ->and(($this->list)(['to' => '2027-01-23'])->json('totals.due_cents'))->toBe(20000)
        ->and(($this->list)(['period' => 'due', 'from' => '2027-01-10', 'status' => 'overdue', 'patient_id' => $this->mariana->value])->json('totals.due_cents'))->toBe(37500);

    $paid = ($this->list)(['period' => 'paid', 'from' => '2027-01-01'])->assertOk();
    expect($paid->json('data.0.due_cents'))->toBeNull()
        ->and($paid->json('totals.due_cents'))->toBeNull();
});

test('RN-FIN-023: an installment paid in full leaves the period of due dates, in the rows, the cards and the totals; paid in part or reversed, it stays', function (): void {
    $this->clock->setTo('2027-01-15 10:00:00');
    $december = fn (): TestResponse => ($this->list)(['period' => 'due', 'from' => '2026-12-01', 'to' => '2026-12-31'])->assertOk();

    ($this->pay)($this->a, 0, 9999, '2027-01-14');
    expect(array_column($december()->json('data'), 'due_cents', 'number'))->toBe(['2026-001' => 1]);

    ($this->pay)($this->a, 0, 1, '2027-01-15');
    expect($december()->json('data'))->toBe([])
        ->and($december()->json('counts'))->toBe(['all' => 0, 'open' => 0, 'settled' => 0, 'overdue' => 0])
        ->and($december()->json('totals'))->toMatchArray(['count' => 0, 'due_cents' => 0])
        ->and(($this->numbers)(['period' => 'due']))->toBe(['2026-003', '2026-001']);

    $payment = $this->getJson("/api/v1/treatment-plans/{$this->a}/installments")->json('data.installments.0.payments.0.id');
    $this->postJson("/api/v1/treatment-plans/{$this->a}/payments/{$payment}/reversal", ['reason' => 'Pix devolvido.'])->assertOk();
    expect(array_column($december()->json('data'), 'number'))->toBe(['2026-001']);
});

test('RN-FIN-020: an overdue account says how many installments are late; one due today or already paid is not', function (): void {
    $late = fn (): array => array_column(($this->list)(['patient_id' => $this->mariana->value])->json('data'), 'overdue_installments', 'number');

    $this->clock->setTo('2027-01-24 10:00:00');
    expect($late())->toBe(['2026-003' => 1, '2026-001' => 1]);

    $this->clock->setTo('2027-01-25 10:00:00');
    expect($late())->toBe(['2026-003' => 1, '2026-001' => 2]);

    ($this->pay)($this->a, 0, 10000, '2027-01-25');
    ($this->pay)($this->c, 0, 4000, '2027-01-25');
    expect($late())->toBe(['2026-003' => 1, '2026-001' => 1]);
});

test('RN-FIN-021: a settled account says the day of its last payment not reversed, and only while settled', function (): void {
    $this->clock->setTo('2027-01-20 10:00:00');
    $settledOn = fn (): ?string => ($this->list)(['number' => '2026-003'])->json('data.0.settled_on');

    ($this->pay)($this->c, 1, 10000, '2027-01-18');
    expect($settledOn())->toBeNull();

    ($this->pay)($this->c, 0, 10000, '2027-01-12');
    expect($settledOn())->toBe('2027-01-18');

    $last = $this->getJson("/api/v1/treatment-plans/{$this->c}/installments")->json('data.installments.1.payments.0.id');
    $this->postJson("/api/v1/treatment-plans/{$this->c}/payments/{$last}/reversal", ['reason' => 'Pix devolvido.'])->assertOk();
    expect($settledOn())->toBeNull();

    ($this->pay)($this->c, 1, 10000, '2027-01-11');
    expect($settledOn())->toBe('2027-01-12');
});

test('RN-FIN-023: a period of payments keeps the accounts paid in it, reversals left out, and the total is what was received in it (D-052)', function (): void {
    $this->clock->setTo('2027-01-15 10:00:00');
    ($this->pay)($this->a, 0, 10000, '2026-12-28');
    ($this->pay)($this->a, 1, 2500, '2027-01-12');
    ($this->pay)($this->c, 0, 10000, '2027-01-10');
    $reversed = $this->getJson("/api/v1/treatment-plans/{$this->c}/installments")->json('data.installments.0.payments.0.id');
    $this->postJson("/api/v1/treatment-plans/{$this->c}/payments/{$reversed}/reversal", ['reason' => 'Pix devolvido.'])->assertOk();

    $january = ($this->list)(['period' => 'paid', 'from' => '2027-01-01', 'to' => '2027-01-31'])->assertOk();
    expect(array_column($january->json('data'), 'number'))->toBe(['2026-001'])
        ->and($january->json('data.0'))->toMatchArray(['received_cents' => 2500, 'paid_cents' => 12500])
        ->and($january->json('totals'))->toMatchArray(['count' => 1, 'received_cents' => 2500, 'paid_cents' => 12500]);

    $all = ($this->list)(['period' => 'paid', 'from' => '2026-12-01'])->assertOk();
    expect(array_column($all->json('data'), 'number'))->toBe(['2026-002', '2026-001'])
        ->and($all->json('totals.received_cents'))->toBe(27500)
        ->and(($this->numbers)(['period' => 'paid', 'to' => '2026-12-27']))->toBe(['2026-002']);
});

test('RN-FIN-023: patient, plan number, table and responsible filter together', function (): void {
    expect(($this->numbers)(['patient_id' => $this->mariana->value]))->toBe(['2026-003', '2026-001'])
        ->and(($this->numbers)(['number' => '002']))->toBe(['2026-002'])
        ->and(($this->numbers)(['number' => '2026-003']))->toBe(['2026-003'])
        ->and(($this->numbers)(['number' => ' 002 ']))->toBe(['2026-002'])
        ->and(($this->numbers)(['number' => '  ']))->toBe(['2026-003', '2026-002', '2026-001'])
        ->and(($this->numbers)(['price_table_id' => $this->odonto->value]))->toBe(['2026-003'])
        ->and(($this->numbers)(['responsible_id' => $this->rui->value]))->toBe(['2026-002'])
        ->and(($this->numbers)(['responsible_id' => $this->maria->value, 'price_table_id' => $this->particular->value]))->toBe(['2026-001'])
        ->and(($this->numbers)(['patient_id' => $this->juliana->value, 'responsible_id' => $this->maria->value]))->toBe([]);
});

test('RN-FIN-023: the text searches the patient\'s name and the procedures, without accents or case', function (): void {
    expect(($this->numbers)(['q' => 'juliana']))->toBe(['2026-002'])
        ->and(($this->numbers)(['q' => 'MARIANA']))->toBe(['2026-003', '2026-001'])
        ->and(($this->numbers)(['q' => 'restauracao']))->toBe(['2026-002'])
        ->and(($this->numbers)(['q' => 'Limpéza']))->toBe(['2026-003', '2026-001'])
        ->and(($this->numbers)(['q' => 'limpeza', 'price_table_id' => $this->particular->value]))->toBe(['2026-001'])
        ->and(($this->numbers)(['q' => 'implante']))->toBe([])
        ->and(($this->numbers)(['q' => '100%']))->toBe([])
        ->and(($this->numbers)(['q' => '%']))->toBe([])
        ->and(($this->numbers)(['q' => '_']))->toBe([])
        ->and(($this->numbers)(['q' => '\\']))->toBe([])
        ->and(($this->numbers)(['q' => ' resina ']))->toBe(['2026-002'])
        ->and(($this->numbers)(['q' => '   ']))->toBe(['2026-003', '2026-002', '2026-001']);
});

test('RN-FIN-023: a removed patient\'s accounts leave the list and its totals (RN-PAC-030)', function (): void {
    $this->deleteJson("/api/v1/patients/{$this->juliana->value}")->assertNoContent();
    app(OutboxRelay::class)->relay(100);

    expect(($this->numbers)())->toBe(['2026-003', '2026-001'])
        ->and(($this->list)()->json('counts'))->toBe(['all' => 2, 'open' => 2, 'settled' => 0, 'overdue' => 0])
        ->and(($this->list)()->json('totals.total_cents'))->toBe(50000);
});

test('RN-FIN-023: 25 accounts a page, the latest first', function (): void {
    $this->clock->setTo('2027-01-05 09:00:00');

    for ($i = 0; $i < 25; $i++) {
        StoredAccount::open($this->clinic, $this->maria, $this->juliana);
    }

    $first = ($this->list)()->assertOk();
    $second = ($this->list)(['page' => 2])->assertOk();
    expect($first->json('data'))->toHaveCount(25)
        ->and($first->json('meta'))->toBe(['page' => 1, 'per_page' => 25, 'pages' => 2])
        ->and($first->json('data.0.approved_on'))->toBe('2027-01-05')
        ->and(array_column($second->json('data'), 'number'))->toBe(['2026-003', '2026-002', '2026-001'])
        ->and($second->json('totals.count'))->toBe(28)
        ->and(($this->list)(['page' => 3])->json('data'))->toBe([]);
});

test('RN-FIN-023: broken filters are refused all at once, and the list needs plans.view', function (): void {
    expect(($this->codes)(($this->list)(['status' => 'pending', 'period' => 'created', 'from' => '2027-02-30', 'to' => '01/01/2027', 'patient_id' => 'x', 'price_table_id' => 'y', 'responsible_id' => 'z'])->assertUnprocessable()))->toBe([
        ['ACCOUNT_STATUS_INVALID', 'status'],
        ['PERIOD_KIND_INVALID', 'period'],
        ['DATE_INVALID', 'from'],
        ['DATE_INVALID', 'to'],
        ['UUID_INVALID', 'patient_id'],
        ['UUID_INVALID', 'price_table_id'],
        ['UUID_INVALID', 'responsible_id'],
    ])
        ->and(($this->codes)(($this->list)(['from' => '2027-02-01', 'to' => '2027-01-31'])->assertUnprocessable()))->toBe([['PERIOD_INVALID', 'to']])
        ->and(($this->codes)(($this->list)(['page' => 0])->assertUnprocessable()))->toBe([['MIN', 'page']])
        ->and(($this->codes)(($this->list)(['page' => 'dois', 'q' => str_repeat('a', 201), 'number' => str_repeat('1', 31)])->assertUnprocessable()))->toEqualCanonicalizing([['INTEGER', 'page'], ['MAX', 'q'], ['MAX', 'number']])
        ->and(($this->list)(['from' => '2027-01-31', 'to' => '2027-01-31'])->status())->toBe(200);

    $fields = ['status', 'period', 'from', 'to', 'patient_id', 'number', 'price_table_id', 'responsible_id', 'q'];
    $arrays = array_fill_keys($fields, ['x']);
    expect(($this->codes)(($this->list)($arrays)->assertUnprocessable()))->toEqualCanonicalizing(array_map(static fn (string $field): array => ['STRING', $field], $fields));
    $long = ['status' => 31, 'period' => 31, 'from' => 31, 'to' => 31, 'patient_id' => 101, 'number' => 31, 'price_table_id' => 101, 'responsible_id' => 101, 'q' => 201];
    expect(($this->codes)(($this->list)(array_map(static fn (int $size): string => str_repeat('1', $size), $long))->assertUnprocessable()))
        ->toEqualCanonicalizing(array_map(static fn (string $field): array => ['MAX', $field], array_keys($long)))
        ->and(($this->codes)(($this->list)(['page' => 100001])->assertUnprocessable()))->toBe([['MAX', 'page']])
        ->and(($this->list)(['page' => 100000])->status())->toBe(200);

    ($this->as)($this->maria);
    $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), ['plans.view']));
    $this->putJson("/api/v1/users/{$this->joana->value}/permissions", ['permissions' => $keys])->assertNoContent();
    ($this->as)($this->joana);
    ($this->list)()->assertForbidden();
});

test('RN-IAM-001: another clinic\'s accounts never enter the list nor its totals (ADR-0004)', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'rafael.couto@outra.example');
    StoredAccount::open($other['clinic'], $other['user']);

    expect(($this->numbers)())->toBe(['2026-003', '2026-002', '2026-001'])
        ->and(($this->list)()->json('totals.count'))->toBe(3);
});

test('RN-PAC-030: the removal arriving twice hides the accounts once and keeps them stored', function (): void {
    $consumer = app(HideRemovedPatientAccounts::class);
    $message = new IntegrationMessage(
        Uuid::generate($this->clock),
        'patients.patient_removed.v1',
        $this->clinic,
        $this->clock->now(),
        ['patient_id' => $this->juliana->value, 'clinic_id' => $this->clinic->value],
    );

    InTenant::run($this->clinic, static function () use ($consumer, $message): void {
        $consumer->handle($message);
        $consumer->handle($message);
    });

    expect(($this->numbers)())->toBe(['2026-003', '2026-001'])
        ->and(StoredAccount::find($this->clinic, new Uuid($this->b))->total()->cents)->toBe(15000);

    expect(fn () => $consumer->handle(new IntegrationMessage(Uuid::generate($this->clock), 'patients.patient_removed.v1', $this->clinic, $this->clock->now(), [])))
        ->toThrow(UnexpectedValueException::class, 'Missing patient_id');
});
