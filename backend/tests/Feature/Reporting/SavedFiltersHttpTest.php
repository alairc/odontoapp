<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Reporting\Application\Reports\ReportLog;
use OdontoApp\Reporting\Application\SavedFilters\ListRecentReports;
use OdontoApp\Reporting\Application\SavedFilters\LivingCriteria;
use OdontoApp\Reporting\Application\SavedFilters\SavedFilterRules;
use OdontoApp\Reporting\Application\SavedFilters\SavedFilterView;
use OdontoApp\Reporting\Application\SavedFilters\SaveFilter;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Reporting\Domain\SavedFilters\FilterName;
use OdontoApp\Reporting\Domain\SavedFilters\ReportCriteria;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilter;
use OdontoApp\Reporting\Domain\SavedFilters\SavedFilterRepository;
use OdontoApp\Reporting\Infrastructure\Persistence\PostgresSavedFilterRepository;
use OdontoApp\Reporting\Interfaces\Http\Requests\SavedFilterRequest;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Audit\DatabaseAuditReader;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Tenancy\InTenant;

/*
 * Saved filters and recent reports (RN-REL-026, R-4) of Clínica Sorriso Vivo
 * on Monday, 2026-12-28, 10:00 in São Paulo. Maria Teles is the titular and a
 * Professional, Rui Almeida a Professional, Joana Lima a Collaborator.
 */

mutates(
    SaveFilter::class,
    SavedFilterRules::class,
    SavedFilterView::class,
    LivingCriteria::class,
    ListRecentReports::class,
    ReportLog::class,
    PostgresSavedFilterRepository::class,
    DatabaseAuditReader::class,
    SavedFilterRequest::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-28 10:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $account = IdentityInput::account();
    $this->clinic = $account['clinic'];
    $this->maria = $account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->save = fn (array $body): TestResponse => $this->postJson('/api/v1/saved-filters', $body);
    $this->saved = fn (): array => $this->getJson('/api/v1/saved-filters')->assertOk()->json('data');
    $this->report = fn (string $report, array $query = []): TestResponse => $this->getJson("/api/v1/reports/{$report}?".http_build_query($query))->assertOk();
    $this->recent = fn (): array => $this->getJson('/api/v1/recent-reports')->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->assertUnprocessable()->json('violations'));
});

test('RN-REL-026: a filter keeps the report, the name, the orientation and the filters, ready for the report\'s route', function (): void {
    $body = ['report' => 'payments', 'name' => ' Meus  recebimentos ', 'orientation' => 'landscape', 'from' => '2026-12-01', 'to' => '2026-12-31', 'responsible' => $this->maria->value, 'payment_method' => 'pix'];
    $saved = ($this->save)($body)->assertCreated()->json('data');

    expect($saved)->toEqual([
        'id' => $saved['id'], 'report' => 'payments', 'name' => 'Meus recebimentos', 'orientation' => 'landscape', 'period' => null,
        'filters' => ['from' => '2026-12-01', 'to' => '2026-12-31', 'responsible' => $this->maria->value, 'payment_method' => 'pix'],
        'dropped' => [],
    ])->and(($this->saved)())->toEqual([$saved]);
    ($this->report)('payments', $saved['filters']);
});

test('RN-REL-026: a relative period moves with the day of the clinic, and opens the report', function (): void {
    ($this->save)(['report' => 'payments', 'name' => 'Mês atual', 'period' => 'current_month'])->assertCreated();
    ($this->save)(['report' => 'birthdays', 'name' => 'Mês anterior', 'period' => 'previous_month', 'insurance' => 'particular'])->assertCreated();
    ($this->save)(['report' => 'overdue', 'name' => 'Últimos 30', 'period' => 'last_30_days', 'responsible' => 'all'])->assertCreated();
    $periods = fn (): array => array_map(static fn (array $f): array => [$f['report'], $f['period'], $f['filters']], ($this->saved)());

    expect($periods())->toEqual([
        ['birthdays', 'previous_month', ['insurance' => 'particular', 'from' => '2026-11-01', 'to' => '2026-11-30']],
        ['overdue', 'last_30_days', ['responsible' => 'all', 'from' => '2026-11-29', 'to' => '2026-12-28']],
        ['payments', 'current_month', ['from' => '2026-12-01', 'to' => '2026-12-31']],
    ]);

    $this->clock->setTo('2027-01-01 00:00:00');
    expect($periods()[2][2])->toBe(['from' => '2027-01-01', 'to' => '2027-01-31']);
});

test('RN-REL-026: without any filter the answer has an empty object, not a list', function (): void {
    $response = ($this->save)(['report' => 'overdue', 'name' => 'Todos os atrasos'])->assertCreated();

    expect($response->getContent())->toContain('"filters":{}')
        ->and($response->json('data.orientation'))->toBe('portrait')
        ->and($this->getJson('/api/v1/saved-filters')->getContent())->toContain('"filters":{}');
});

test('RN-REL-026: a filter is renamed, updated and removed; the report stays', function (): void {
    $id = ($this->save)(['report' => 'patients_to_return', 'name' => 'Retorno', 'months' => 6])->json('data.id');
    $this->putJson("/api/v1/saved-filters/{$id}", ['report' => 'overdue', 'name' => 'RETORNO', 'months' => 12, 'orientation' => 'landscape'])->assertOk()
        ->assertJsonPath('data.name', 'RETORNO')->assertJsonPath('data.filters.months', 12)->assertJsonPath('data.report', 'patients_to_return');
    $this->putJson("/api/v1/saved-filters/{$id}", ['name' => 'Retorno anual', 'months' => 12])->assertOk();

    expect(array_column(($this->saved)(), 'name'))->toBe(['Retorno anual']);
    $this->deleteJson("/api/v1/saved-filters/{$id}")->assertNoContent();
    $this->deleteJson("/api/v1/saved-filters/{$id}")->assertNotFound()->assertJsonPath('code', 'SAVED_FILTER_NOT_FOUND');
    expect(($this->saved)())->toBe([]);
});

test('RN-REL-026: the filters are personal: a colleague neither sees, changes nor removes them, and may use the same name', function (): void {
    $id = ($this->save)(['report' => 'overdue', 'name' => 'Atrasados'])->json('data.id');
    ($this->as)($this->joana);

    expect(($this->saved)())->toBe([]);
    $this->putJson("/api/v1/saved-filters/{$id}", ['name' => 'Tomado'])->assertNotFound()->assertJsonPath('code', 'SAVED_FILTER_NOT_FOUND');
    $this->deleteJson("/api/v1/saved-filters/{$id}")->assertNotFound();
    ($this->save)(['report' => 'overdue', 'name' => 'Atrasados'])->assertCreated();
    ($this->as)($this->maria);
    expect(array_column(($this->saved)(), 'name'))->toBe(['Atrasados']);
});

test('RN-REL-026: the name is unique for the user in the report, ignoring case and accents', function (): void {
    $id = ($this->save)(['report' => 'overdue', 'name' => 'Mês'])->json('data.id');
    ($this->save)(['report' => 'patients_to_return', 'name' => 'Mês'])->assertCreated();
    ($this->save)(['report' => 'overdue', 'name' => 'Outro'])->assertCreated();

    expect(($this->codes)(($this->save)(['report' => 'overdue', 'name' => 'MES'])))->toBe([['SAVED_FILTER_DUPLICATED', 'name']])
        ->and(($this->codes)($this->putJson("/api/v1/saved-filters/{$id}", ['name' => 'outro'])))->toBe([['SAVED_FILTER_DUPLICATED', 'name']]);
});

test('RN-REL-026: up to 20 filters per user, of every report together', function (): void {
    foreach (range(1, 20) as $n) {
        ($this->save)(['report' => $n % 2 === 0 ? 'overdue' : 'patients_to_return', 'name' => "Filtro {$n}"])->assertCreated();
    }

    ($this->save)(['report' => 'overdue', 'name' => 'Mais um'])->assertUnprocessable()->assertJsonPath('code', 'SAVED_FILTERS_TOO_MANY');
    ($this->as)($this->joana);
    ($this->save)(['report' => 'overdue', 'name' => 'Mais um'])->assertCreated();
});

test('RN-REL-026: every broken field comes at once, by the rules of the report itself', function (array $body, array $codes): void {
    expect(($this->codes)(($this->save)($body)))->toBe($codes);
})->with([
    'no report' => [['name' => 'Filtro'], [['REPORT_INVALID', 'report']]],
    'unknown report' => [['report' => 'x', 'name' => 'Filtro'], [['REPORT_INVALID', 'report']]],
    'everything' => [
        ['report' => 'payments', 'name' => 'x', 'orientation' => 'x', 'months' => 3, 'responsible' => 'x', 'payment_method' => 'x'],
        [['FILTER_NAME_INVALID', 'name'], ['ORIENTATION_INVALID', 'orientation'], ['FILTER_NOT_OF_REPORT', 'months'], ['DATE_REQUIRED', 'from'], ['DATE_REQUIRED', 'to'], ['UUID_INVALID', 'responsible'], ['PAYMENT_METHOD_INVALID', 'payment_method']],
    ],
    'more than a year' => [['report' => 'birthdays', 'name' => 'Ano', 'from' => '2025-01-01', 'to' => '2026-12-31', 'insurance' => 'x', 'professional_id' => 'x'], [['PERIOD_TOO_LONG', 'to'], ['UUID_INVALID', 'insurance'], ['UUID_INVALID', 'professional_id']]],
    'attended without a period' => [['report' => 'attended_patients', 'name' => 'Ano'], [['DATE_REQUIRED', 'from'], ['DATE_REQUIRED', 'to']]],
    'inverted' => [['report' => 'overdue', 'name' => 'Ano', 'from' => '2026-12-02', 'to' => '2026-12-01', 'price_table_id' => 'x'], [['PERIOD_INVALID', 'to'], ['UUID_INVALID', 'price_table_id']]],
    'months' => [['report' => 'patients_to_return', 'name' => 'Ano', 'months' => 25], [['RETURN_MONTHS_INVALID', 'months']]],
    'unknown period' => [['report' => 'payments', 'name' => 'Ano', 'period' => 'x'], [['RELATIVE_PERIOD_INVALID', 'period']]],
    'a period the report has not' => [['report' => 'patients_to_return', 'name' => 'Ano', 'period' => 'current_month'], [['RELATIVE_PERIOD_INVALID', 'period']]],
    'dates and period' => [['report' => 'payments', 'name' => 'Ano', 'period' => 'current_month', 'to' => '2026-12-31'], [['PERIOD_AMBIGUOUS', 'period']]],
]);

test('RN-REL-026: a field of the wrong type is refused, never dropped in silence', function (): void {
    $fields = ['from', 'to', 'responsible', 'price_table_id', 'payment_method', 'professional_id', 'insurance', 'report', 'period', 'orientation', 'name', 'months'];
    $response = ($this->save)(array_fill_keys($fields, ['x']))->assertUnprocessable();

    expect(array_values(array_unique(array_column($response->json('violations'), 'field'))))->toEqualCanonicalizing($fields);
});

test('RN-REL-026: what another window did meanwhile is never lost: the name taken and the older version are refused', function (): void {
    $id = ($this->save)(['report' => 'overdue', 'name' => 'Atrasados', 'from' => '2026-12-01'])->json('data.id');
    $code = function (callable $write): string {
        try {
            InTenant::run($this->clinic, fn () => $write(app(SavedFilterRepository::class)));
        } catch (DomainException $error) {
            return $error->violations[0]->code ?? $error->errorCode;
        }

        return 'saved';
    };
    $new = new Uuid('01936a00-0000-7000-8000-0000000000bb');
    $criteria = new ReportCriteria(ReportKey::Overdue, []);

    expect($code(fn (SavedFilterRepository $filters) => $filters->save(SavedFilter::create($new, $this->clinic, $this->maria, new FilterName('atrasados'), $criteria, PageOrientation::Portrait))))->toBe('SAVED_FILTER_DUPLICATED')
        ->and($code(function (SavedFilterRepository $filters) use ($id, $criteria): void {
            [$mine, $theirs] = [$filters->get(new Uuid($id), $this->maria), $filters->get(new Uuid($id), $this->maria)];
            $theirs->change(new FilterName('Outra janela'), $criteria, PageOrientation::Portrait);
            $filters->save($theirs);
            $mine->change(new FilterName('Minha'), $criteria, PageOrientation::Portrait);
            $filters->save($mine);
        }))->toBe('VERSION_CONFLICT');
});

test('RN-REL-026: a professional who left and a table that is gone drop out of the filter, saying which', function (): void {
    $table = CatalogInput::insuranceTable($this->clinic, 'Convênio Sorriso');
    ($this->save)(['report' => 'overdue', 'name' => 'Do Rui', 'responsible' => $this->rui->value, 'price_table_id' => $table->value, 'from' => '2026-12-01'])->assertCreated()->assertJsonPath('data.dropped', []);
    ($this->save)(['report' => 'birthdays', 'name' => 'Do Rui', 'period' => 'current_month', 'professional_id' => $this->rui->value, 'insurance' => $table->value])->assertCreated();
    ($this->report)('birthdays', ['from' => '2026-12-01', 'to' => '2026-12-31', 'professional_id' => $this->rui->value]);
    InTenant::run($this->clinic, fn () => DB::table('catalog.price_tables')->where('table_id', $table->value)->delete());
    $this->deleteJson("/api/v1/users/{$this->rui->value}")->assertSuccessful();

    expect(array_map(static fn (array $f): array => [$f['filters'], $f['dropped']], ($this->saved)()))->toEqual([
        [['from' => '2026-12-01', 'to' => '2026-12-31'], ['insurance', 'professional_id']],
        [['from' => '2026-12-01'], ['responsible', 'price_table_id']],
    ])->and(($this->recent)()[0]['dropped'])->toBe(['professional_id']);
});

test('RN-REL-026: the recent reports are the user\'s own, the newest first, one per report and filters whatever the format', function (): void {
    ($this->report)('patients-to-return', ['months' => 6]);
    $this->clock->setTo('2026-12-28 10:01:00');
    ($this->report)('overdue', ['responsible' => 'all']);
    $this->clock->setTo('2026-12-28 10:02:00');
    ($this->report)('payments', ['from' => '2026-12-01', 'to' => '2026-12-31', 'payment_method' => 'pix']);
    $this->clock->setTo('2026-12-28 10:03:00');
    $this->getJson('/api/v1/reports/patients-to-return/export?format=csv&months=6')->assertOk();
    ($this->as)($this->joana);
    ($this->report)('patients-to-return', ['months' => 9]);
    ($this->as)($this->maria);

    expect(($this->recent)())->toEqual([
        ['report' => 'patients_to_return', 'format' => 'csv', 'rows' => 0, 'generated_at' => '2026-12-28T13:03:00.000Z', 'filters' => ['months' => 6], 'dropped' => []],
        ['report' => 'payments', 'format' => 'screen', 'rows' => 0, 'generated_at' => '2026-12-28T13:02:00.000Z', 'filters' => ['from' => '2026-12-01', 'to' => '2026-12-31', 'payment_method' => 'pix', 'responsible' => $this->maria->value], 'dropped' => []],
        ['report' => 'overdue', 'format' => 'screen', 'rows' => 0, 'generated_at' => '2026-12-28T13:01:00.000Z', 'filters' => ['responsible' => 'all'], 'dropped' => []],
    ]);
});

test('RN-REL-026: only 10 recent reports, of the last 30 days', function (): void {
    $this->clock->setTo('2026-11-28 09:59:59');
    ($this->report)('patients-to-return', ['months' => 24]);
    $this->clock->setTo('2026-11-28 10:00:00');
    ($this->report)('patients-to-return', ['months' => 23]);
    $this->clock->setTo('2026-12-28 10:00:00');
    expect(array_column(array_column(($this->recent)(), 'filters'), 'months'))->toBe([23]);

    foreach (range(1, 11) as $months) {
        $this->clock->setTo("2026-12-28 10:{$months}:00");
        ($this->report)('patients-to-return', ['months' => $months]);
    }

    expect(array_column(array_column(($this->recent)(), 'filters'), 'months'))->toBe([11, 10, 9, 8, 7, 6, 5, 4, 3, 2]);
});

test('RN-REL-002: a saved filter or a recent report opens nothing without the permission of now', function (): void {
    ($this->as)($this->joana);
    ($this->save)(['report' => 'patients_to_return', 'name' => 'Retorno'])->assertCreated();
    ($this->report)('patients-to-return');
    ($this->as)($this->maria);
    $this->putJson("/api/v1/users/{$this->joana->value}/permissions", ['permissions' => array_values(array_diff(app(PermissionCatalog::class)->keys(), ['reports.view']))])->assertNoContent();
    ($this->as)($this->joana);

    expect(($this->saved)())->toHaveCount(1)->and(($this->recent)())->toHaveCount(1);
    $this->getJson('/api/v1/reports/patients-to-return?'.http_build_query(($this->recent)()[0]['filters']))->assertForbidden();
});
