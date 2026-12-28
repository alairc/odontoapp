<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresOverdueAccounts;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresReceivedPayments;
use OdontoApp\Reporting\Application\Authorization\FinancialAccess;
use OdontoApp\Reporting\Application\Financial\ViewOverdueReport;
use OdontoApp\Reporting\Application\Financial\ViewPaymentsReport;
use OdontoApp\Reporting\Application\Reports\ReportInput;
use OdontoApp\Reporting\Application\Reports\ReportPage;
use OdontoApp\Reporting\Interfaces\Http\Requests\OverdueReportRequest;
use OdontoApp\Reporting\Interfaces\Http\Requests\PaymentsReportRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresPlanRefunds;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Patients\RemovedDebtor;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\Reporting\FinancialScenario;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The financial reports (RN-REL-020, RN-REL-024, R-3) of Clínica Sorriso Vivo
 * on Sunday, 2026-12-27, 10:00 in São Paulo. Maria Teles is the titular and a
 * Professional, Rui Almeida a Professional, Joana Lima a Collaborator; the
 * plans are the FinancialScenario's.
 */

mutates(
    ViewOverdueReport::class,
    ViewPaymentsReport::class,
    FinancialAccess::class,
    ReportInput::class,
    ReportPage::class,
    OverdueReportRequest::class,
    PaymentsReportRequest::class,
    PostgresOverdueAccounts::class,
    PostgresReceivedPayments::class,
    PostgresPlanRefunds::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-27 10:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);
    $this->juliana = AppointmentInput::patient($this->clinic, 'Juliana Prado');

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->finance = fn (): array => FinancialScenario::run($this, $this->clock, $this->clinic, $this->maria, $this->rui, $this->mariana, $this->juliana);
    $this->overdue = fn (array $query = ['responsible' => 'all']): TestResponse => $this->getJson('/api/v1/reports/overdue?'.http_build_query($query));
    $this->payments = fn (array $query = []): TestResponse => $this->getJson('/api/v1/reports/payments?'.http_build_query(['from' => '2026-12-01', 'to' => '2026-12-31', 'responsible' => 'all', ...$query]));
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->without = function (Uuid $user, string $key): void {
        ($this->as)($this->maria);
        $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), [$key]));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
    };
    $this->particular = fn (): string => InTenant::run($this->clinic, static fn (): string => (string) app(PriceTables::class)->particularId());
    $this->audited = fn (): array => InTenant::run($this->clinic, static fn (): array => DB::table('shared.audit_log')
        ->where('action', 'reporting.report_generated')->orderByRaw("metadata->>'report'")->pluck('metadata')
        ->map(static fn (string $metadata): array => json_decode($metadata, true))->all());
    /* Plan letters of the lines of the overdue report. */
    $this->letters = static fn (TestResponse $response, array $plans): array => array_map(
        static fn (array $line): string => (string) array_search($line['plan']['id'], $plans, true),
        $response->assertOk()->json('data'),
    );
});

test('RN-REL-020: a line per plan with its overdue installments, the patient\'s subtotal and the total; only the balance of one paid in part', function (): void {
    $plans = ($this->finance)();
    InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update(['cpf' => '52998224725', 'mobile' => '11987654321']));
    $report = ($this->overdue)()->assertOk();
    $particular = ($this->particular)();
    $line = fn (string $plan, int $cents, int $days, array $installment): array => [
        'patient' => ['id' => $this->mariana->value, 'name' => 'Mariana Lopes', 'masked_cpf' => $report->json('data.0.patient.masked_cpf'), 'mobile' => '11987654321', 'overdue_cents' => 19000],
        'plan' => ['id' => $plans[$plan], 'number' => $plan === 'A' ? '2026-001' : '2026-003'],
        'responsible' => ['id' => $this->maria->value, 'name' => 'Maria Teles'],
        'price_table' => ['id' => $particular, 'name' => 'Particular'],
        'overdue_cents' => $cents,
        'days_overdue' => $days,
        'installments' => [$installment],
    ];

    expect($report->json('data'))->toBe([
        $line('A', 4000, 30, ['number' => 1, 'due_date' => '2026-11-27', 'days_overdue' => 30, 'balance_cents' => 4000, 'payment_method' => 'pix']),
        $line('C', 15000, 7, ['number' => 1, 'due_date' => '2026-12-20', 'days_overdue' => 7, 'balance_cents' => 15000, 'payment_method' => 'pix']),
    ])
        ->and($report->json('totals'))->toBe(['cents' => 19000, 'installments' => 2, 'plans' => 2, 'patients' => 1])
        ->and($report->json('responsible_id'))->toBeNull()
        ->and($report->json('meta'))->toMatchArray(['page' => 1, 'per_page' => 50, 'pages' => 1, 'rows' => 2]);
});

test('RN-REL-011: the CPF comes masked, and the full one nowhere in the answer', function (): void {
    ($this->finance)();
    InTenant::run($this->clinic, fn () => DB::table('patients.patients')->where('patient_id', $this->mariana->value)->update(['cpf' => '52998224725']));
    $report = ($this->overdue)();

    expect($report->json('data.0.patient.masked_cpf'))->toContain('*')
        ->and($report->content())->not->toContain('52998224725')->not->toContain('529.982.247-25');
});

test('RN-REL-020: the longest overdue comes first, by patient and then by plan, with the patient\'s plans together', function (): void {
    $plans = ($this->finance)();
    $this->clock->setTo('2027-01-10 10:00:00');
    $report = ($this->overdue)();

    expect(($this->letters)($report, $plans))->toBe(['A', 'C', 'D'])
        ->and($report->json('data.0.installments.*.number'))->toBe([1, 2])
        ->and($report->json('data.0.overdue_cents'))->toBe(14000)
        ->and($report->json('data.0.days_overdue'))->toBe(44)
        ->and($report->json('data.*.patient.overdue_cents'))->toBe([29000, 29000, 7500])
        ->and($report->json('totals'))->toBe(['cents' => 36500, 'installments' => 4, 'plans' => 3, 'patients' => 2]);

    /* From 2027-01-03 on, only what falls due later: D, of 01-03, is then older than A and C, of 01-27 and 01-20. */
    $this->clock->setTo('2027-02-10 10:00:00');
    $later = ($this->overdue)(['responsible' => 'all', 'from' => '2027-01-03']);
    expect(($this->letters)($later, $plans))->toBe(['D', 'C', 'A'])
        ->and($later->json('data.0.installments.*.balance_cents'))->toBe([7500, 6500]);
});

test('RN-REL-020: the due period only narrows the overdue installments, both days included, and never brings one not overdue yet', function (): void {
    $plans = ($this->finance)();
    $letters = fn (array $query): array => ($this->letters)(($this->overdue)(['responsible' => 'all', ...$query]), $plans);

    expect($letters(['from' => '2026-11-27', 'to' => '2026-11-27']))->toBe(['A'])
        ->and($letters(['from' => '2026-11-28', 'to' => '2026-12-19']))->toBe([])
        ->and($letters(['from' => '2026-12-20']))->toBe(['C'])
        ->and($letters(['to' => '2026-12-20']))->toBe(['A', 'C'])
        ->and($letters(['from' => '2026-12-27', 'to' => '2027-12-31']))->toBe([])
        ->and(($this->overdue)(['responsible' => 'all', 'to' => '2026-12-19'])->json('data.0.patient.overdue_cents'))->toBe(4000)
        ->and(($this->overdue)(['responsible' => 'all', 'from' => '2027-01-01'])->json('totals'))->toBe(['cents' => 0, 'installments' => 0, 'plans' => 0, 'patients' => 0]);
});

test('RN-REL-020: the responsible and the price table of the plan filter it', function (): void {
    $plans = ($this->finance)();
    $this->clock->setTo('2027-01-10 10:00:00');
    $letters = fn (array $query): array => ($this->letters)(($this->overdue)($query), $plans);

    expect($letters(['responsible' => $this->rui->value]))->toBe(['D'])
        ->and($letters(['responsible' => $this->maria->value]))->toBe(['A', 'C'])
        ->and($letters([]))->toBe(['A', 'C'])
        ->and($letters(['responsible' => 'all', 'price_table_id' => ($this->particular)()]))->toBe(['A', 'C', 'D'])
        ->and($letters(['responsible' => 'all', 'price_table_id' => $this->rui->value]))->toBe([]);
});

test('RN-REL-020: a removed patient and a cancelled plan leave the report', function (): void {
    $plans = ($this->finance)();
    InTenant::run($this->clinic, static fn () => DB::table('receivables.plan_accounts')->where('plan_id', $plans['A'])->update(['patient_removed' => true]));
    expect(($this->letters)(($this->overdue)(), $plans))->toBe(['C']);

    $version = $this->getJson("/api/v1/treatment-plans/{$plans['C']}")->json('data.version');
    $this->postJson("/api/v1/treatment-plans/{$plans['C']}/cancellation", ['version' => $version, 'reason' => 'Paciente desistiu.', 'refund_cents' => 0, 'retained_cents' => 0])->assertOk();
    app(OutboxRelay::class)->relay(100);
    expect(($this->overdue)()->json('data'))->toBe([]);
});

test('CA-REL-003: the totals of the reports are the dashboard\'s', function (): void {
    ($this->finance)();
    $financial = $this->getJson('/api/v1/dashboard?professional=all')->json('data.financial');
    $totals = ($this->overdue)()->json('totals');
    $payments = ($this->payments)(['to' => '2026-12-27'])->json('totals');

    expect(['cents' => $totals['cents'], 'installments' => $totals['installments'], 'patients' => $totals['patients']])->toBe($financial['overdue'])
        ->and($payments['cents'])->toBe($financial['received']['cents'])
        ->and($payments['refunded_cents'])->toBe($financial['received']['refunded_cents']);
});

test('RN-REL-024: the payments of the period not reversed, of a plan cancelled later too, with the sums by method and responsible and the refund apart (CA-REL-005)', function (): void {
    $plans = ($this->finance)();
    $report = ($this->payments)()->assertOk();
    $maria = ['id' => $this->maria->value, 'name' => 'Maria Teles'];
    $rui = ['id' => $this->rui->value, 'name' => 'Rui Almeida'];
    $lines = $report->json('data');

    expect(array_map(static fn (array $line): array => [$line['paid_on'], array_search($line['plan']['id'], $plans, true), $line['installment_number'], $line['amount_cents']], $lines))
        ->toBe([['2026-12-01', 'A', 1, 2000], ['2026-12-15', 'E', 1, 30000], ['2026-12-27', 'D', 2, 1000]])
        ->and(array_diff_key($lines[2], ['id' => true]))->toBe([
            'paid_on' => '2026-12-27',
            'patient' => ['id' => $this->juliana->value, 'name' => 'Juliana Prado', 'removed' => false],
            'plan' => ['id' => $plans['D'], 'number' => '2026-004'],
            'installment_number' => 2,
            'payment_method' => 'pix',
            'responsible' => $rui,
            'amount_cents' => 1000,
        ])
        ->and($report->json('totals'))->toBe(['payments' => 3, 'cents' => 33000, 'refunded_cents' => 10000])
        ->and($report->json('by_method'))->toBe([['payment_method' => 'pix', 'payments' => 3, 'cents' => 33000]])
        ->and($report->json('by_responsible'))->toBe([
            ['responsible' => $maria, 'payments' => 2, 'cents' => 32000],
            ['responsible' => $rui, 'payments' => 1, 'cents' => 1000],
        ])
        ->and($report->json('responsible_id'))->toBeNull()
        ->and($report->json('meta'))->toMatchArray(['page' => 1, 'per_page' => 50, 'pages' => 1, 'rows' => 3]);
});

test('RN-REL-024: the period, both days included, the method and the responsible filter the payments, the sums and the refund', function (): void {
    ($this->finance)();
    InTenant::run($this->clinic, static fn () => DB::table('receivables.payments')->where('amount_cents', 2000)->update(['payment_method' => 'cash']));
    $totals = fn (array $query): array => array_values(($this->payments)($query)->assertOk()->json('totals'));

    expect($totals(['from' => '2026-12-01', 'to' => '2026-12-01']))->toBe([1, 2000, 0])
        ->and($totals(['from' => '2026-12-02', 'to' => '2026-12-14']))->toBe([0, 0, 0])
        ->and($totals(['from' => '2026-12-26', 'to' => '2026-12-27']))->toBe([1, 1000, 10000])
        ->and($totals(['payment_method' => 'cash']))->toBe([1, 2000, 0])
        ->and($totals(['payment_method' => 'pix']))->toBe([2, 31000, 10000])
        ->and($totals(['responsible' => $this->rui->value]))->toBe([1, 1000, 0])
        ->and($totals(['responsible' => $this->maria->value]))->toBe([2, 32000, 10000])
        ->and(($this->payments)()->json('by_method'))->toBe([
            ['payment_method' => 'pix', 'payments' => 2, 'cents' => 31000],
            ['payment_method' => 'cash', 'payments' => 1, 'cents' => 2000],
        ]);
});

test('RN-REL-004: a removed patient\'s payment counts, marked as removed and without the name (RN-PAC-030)', function (): void {
    ($this->finance)();
    RemovedDebtor::remove($this->clinic, $this->juliana, $this->maria);
    $report = ($this->payments)();

    expect($report->json('totals.cents'))->toBe(33000)
        ->and($report->json('data.1.patient'))->toBe(['id' => $this->juliana->value, 'name' => null, 'removed' => true])
        ->and($report->content())->not->toContain('Juliana');
});

test('RN-REL-003: a Professional without reports.financial sees only their own plans; a Collaborator without it, nothing (CA-REL-004)', function (): void {
    $plans = ($this->finance)();
    $this->clock->setTo('2027-01-10 10:00:00');
    ($this->without)($this->rui, 'reports.financial');
    ($this->without)($this->joana, 'reports.financial');

    ($this->as)($this->rui);
    foreach ([[], ['responsible' => 'all'], ['responsible' => $this->rui->value]] as $query) {
        expect(($this->letters)(($this->overdue)($query), $plans))->toBe(['D']);
    }
    expect(($this->overdue)()->json('responsible_id'))->toBe($this->rui->value)
        ->and(($this->payments)()->json('totals.cents'))->toBe(1000)
        ->and(($this->audited)()[0])->toMatchArray(['filter_responsible_id' => $this->rui->value]);
    ($this->overdue)(['responsible' => $this->maria->value])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'reports.financial');
    ($this->payments)(['responsible' => $this->maria->value])->assertForbidden();

    ($this->as)($this->joana);
    $recorded = count(($this->audited)());
    ($this->overdue)([])->assertForbidden();
    ($this->overdue)(['responsible' => $this->joana->value])->assertForbidden();
    ($this->payments)()->assertForbidden();
    expect(($this->audited)())->toHaveCount($recorded);
});

test('RN-REL-002: reports.financial opens the whole clinic to a Collaborator and to a Professional', function (): void {
    $plans = ($this->finance)();
    $this->clock->setTo('2027-01-10 10:00:00');

    ($this->as)($this->joana);
    expect(($this->letters)(($this->overdue)([]), $plans))->toBe(['A', 'C', 'D']);
    ($this->as)($this->rui);
    expect(($this->letters)(($this->overdue)([]), $plans))->toBe(['D'])
        ->and(($this->letters)(($this->overdue)(), $plans))->toBe(['A', 'C', 'D']);
});

test('RN-REL-010: 50 lines a page, with the totals of the whole report; RN-REL-025: turning the page is not audited again', function (): void {
    $this->clock->setTo('2026-11-25 09:00:00');
    foreach (range(1, 51) as $ignored) {
        StoredAccount::open($this->clinic, $this->maria, $this->mariana, true);
    }
    $this->clock->setTo('2026-12-27 10:00:00');

    foreach ([[$this->overdue, 'cents'], [$this->payments, 'cents']] as $index => [$report, $sum]) {
        $filters = $index === 0 ? ['responsible' => 'all'] : ['from' => '2026-11-01'];
        $first = $report($filters)->assertOk();
        $generation = $first->json('meta.generation_id');
        $second = $report([...$filters, 'page' => 2, 'generation' => $generation])->assertOk();

        expect($first->json('data'))->toHaveCount(50)
            ->and($first->json('meta'))->toBe(['page' => 1, 'per_page' => 50, 'pages' => 2, 'rows' => 51, 'generation_id' => $generation])
            ->and($second->json('data'))->toHaveCount(1)
            ->and($second->json('data.0'))->not->toBeIn($first->json('data'))
            ->and($second->json('meta'))->toBe(['page' => 2, 'per_page' => 50, 'pages' => 2, 'rows' => 51, 'generation_id' => $generation])
            ->and($second->json("totals.{$sum}"))->toBe(510000)
            ->and(($this->audited)())->toHaveCount($index + 1);
    }
});

test('RN-REL-025: the audit has the filters and the number of lines, and no patient\'s name (CA-REL-009)', function (): void {
    ($this->finance)();
    $table = ($this->particular)();
    ($this->overdue)(['responsible' => $this->maria->value, 'price_table_id' => $table, 'from' => '2026-11-01', 'to' => '2026-12-26'])->assertOk();
    ($this->payments)(['payment_method' => 'pix'])->assertOk();
    $audited = ($this->audited)();

    expect($audited)->toHaveCount(2)
        ->and($audited[0])->toEqual(['report' => 'overdue', 'format' => 'screen', 'rows' => 2, 'filter_responsible_id' => $this->maria->value, 'filter_price_table_id' => $table, 'filter_from' => '2026-11-01', 'filter_to' => '2026-12-26'])
        ->and($audited[1])->toEqual(['report' => 'payments', 'format' => 'screen', 'rows' => 3, 'filter_from' => '2026-12-01', 'filter_to' => '2026-12-31', 'filter_payment_method' => 'pix'])
        ->and(json_encode($audited))->not->toContain('Mariana')->not->toContain('Juliana');
});

test('RN-REL-020, RN-REL-024: every broken filter comes at once, nothing is audited, and the reports need a login', function (): void {
    expect(($this->codes)(($this->overdue)(['responsible' => 'x', 'price_table_id' => 'y', 'from' => '2026-02-30', 'to' => '27/12/2026', 'generation' => 'z'])->assertUnprocessable()))
        ->toBe([['UUID_INVALID', 'responsible'], ['UUID_INVALID', 'price_table_id'], ['DATE_INVALID', 'from'], ['DATE_INVALID', 'to'], ['UUID_INVALID', 'generation']])
        ->and(($this->codes)(($this->overdue)(['from' => '2026-12-02', 'to' => '2026-12-01'])->assertUnprocessable()))->toBe([['PERIOD_INVALID', 'to']])
        ->and(($this->codes)($this->getJson('/api/v1/reports/payments?payment_method=gold')->assertUnprocessable()))
        ->toBe([['DATE_REQUIRED', 'from'], ['DATE_REQUIRED', 'to'], ['PAYMENT_METHOD_INVALID', 'payment_method']])
        ->and(($this->codes)(($this->overdue)(['page' => 0])->assertUnprocessable()))->toBe([['MIN', 'page']])
        ->and(($this->codes)(($this->payments)(['page' => 0])->assertUnprocessable()))->toBe([['MIN', 'page']])
        ->and(($this->audited)())->toBe([]);

    $this->app['auth']->forgetGuards();
    ($this->overdue)()->assertUnauthorized();
    ($this->payments)()->assertUnauthorized();
});

test('RN-REL-020, RN-REL-024: the shape of each filter: empty is not used, one text of limited length', function (string $report, string $field, int $max): void {
    $send = fn (string $query): TestResponse => $this->getJson("/api/v1/reports/{$report}?".($report === 'payments' && ! in_array($field, ['from', 'to'], true) ? 'from=2026-12-01&to=2026-12-31&' : '').$query);
    $shape = fn (string $query): array => array_values(array_filter(($this->codes)($send($query)->assertUnprocessable()), static fn (array $v): bool => $v[1] === $field));

    expect($shape("{$field}[]=x"))->toBe([['STRING', $field]])
        ->and($shape($field.'='.str_repeat('a', $max + 1)))->toBe([['MAX', $field]])
        ->and($shape($field.'='.str_repeat('a', $max))[0][0])->not->toBe('MAX');

    if ($report === 'payments' && in_array($field, ['from', 'to'], true)) {
        expect($shape("{$field}="))->toBe([['DATE_REQUIRED', $field]]);
    } else {
        $send("{$field}=")->assertOk();
    }
})->with([
    ['overdue', 'responsible', 100], ['overdue', 'price_table_id', 100], ['overdue', 'from', 30], ['overdue', 'to', 30], ['overdue', 'generation', 100],
    ['payments', 'responsible', 100], ['payments', 'payment_method', 30], ['payments', 'from', 30], ['payments', 'to', 30], ['payments', 'generation', 100],
]);

test('RN-REL-010: the page is a whole number from 1 to 100000, the first when empty', function (string $report): void {
    $send = fn (string $page): TestResponse => $this->getJson("/api/v1/reports/{$report}?from=2026-12-01&to=2026-12-31&page={$page}");

    expect(($this->codes)($send('x')->assertUnprocessable()))->toContain(['INTEGER', 'page'])
        ->and(($this->codes)($send('100001')->assertUnprocessable()))->toBe([['MAX', 'page']])
        ->and($send('100000')->assertOk()->json('meta.page'))->toBe(100000)
        ->and($send('')->assertOk()->json('meta.page'))->toBe(1);
})->with(['overdue', 'payments']);

test('RN-REL-024: the line has the payment\'s id; asked for one responsible, the answer and the audit say whose it is', function (): void {
    $plans = ($this->finance)();
    $payment = $this->getJson("/api/v1/treatment-plans/{$plans['D']}/installments")->json('data.installments.1.payments.0.id');
    $report = ($this->payments)(['responsible' => $this->rui->value]);

    expect($report->json('data.*.id'))->toBe([$payment])
        ->and($report->json('responsible_id'))->toBe($this->rui->value)
        ->and(($this->audited)()[0])->toMatchArray(['filter_responsible_id' => $this->rui->value]);
});

test('RN-IAM-001: another clinic\'s accounts and payments never enter the reports (ADR-0004)', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'rafael.couto@outra.example');
    $this->clock->setTo('2026-11-25 09:00:00');
    StoredAccount::open($other['clinic'], $other['user'], null, true);
    $this->clock->setTo('2026-12-27 10:00:00');

    foreach (['all', $other['user']->value] as $responsible) {
        expect(($this->overdue)(['responsible' => $responsible])->json('totals.cents'))->toBe(0)
            ->and(($this->payments)(['from' => '2026-11-01', 'responsible' => $responsible])->json('totals.cents'))->toBe(0);
    }

    ($this->as)($other['user']);
    expect(($this->overdue)()->json('totals.cents'))->toBe(10000)
        ->and(($this->payments)(['from' => '2026-11-01'])->json('totals.cents'))->toBe(10000);
});
