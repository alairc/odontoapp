<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Application\Authorization\ResponsibleRule;
use OdontoApp\TreatmentPlans\Application\Plans\ChangePlan;
use OdontoApp\TreatmentPlans\Application\Plans\CreatePlan;
use OdontoApp\TreatmentPlans\Application\Plans\DiscardPlan;
use OdontoApp\TreatmentPlans\Application\Plans\ListPatientPlans;
use OdontoApp\TreatmentPlans\Application\Plans\PlansDesk;
use OdontoApp\TreatmentPlans\Application\Plans\PlanView;
use OdontoApp\TreatmentPlans\Application\Plans\RefusePlan;
use OdontoApp\TreatmentPlans\Application\Plans\ShowPlan;
use OdontoApp\TreatmentPlans\Infrastructure\Persistence\PostgresTreatmentPlanRepository;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\PlanRequest;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Budgets (PRD-006 §2, TP-1): number, items with teeth, discount, refusal and
 * discard. Today is Thursday, 2026-12-24, 09:00 in São Paulo. Maria Teles is
 * the titular and a Professional; Rui Almeida is a Professional; Joana Lima is
 * at the reception. Mariana Lopes is the patient.
 */

mutates(
    CreatePlan::class,
    ChangePlan::class,
    RefusePlan::class,
    DiscardPlan::class,
    ShowPlan::class,
    ListPatientPlans::class,
    PlansDesk::class,
    PlanView::class,
    PlanRequest::class,
    ResponsibleRule::class,
    PostgresTreatmentPlanRepository::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);

    $this->particular = CatalogInput::particular($this->clinic);
    $this->odonto = CatalogInput::insuranceTable($this->clinic, 'Odonto Saúde');
    $dentistica = CatalogInput::group($this->clinic, 'Dentística');
    $this->resina = CatalogInput::procedure($this->clinic, $dentistica, 'Restauração em resina');
    $this->limpeza = CatalogInput::procedure($this->clinic, $dentistica, 'Profilaxia e limpeza');
    $this->clareamento = CatalogInput::procedure($this->clinic, $dentistica, 'Clareamento caseiro');
    $this->inactive = CatalogInput::procedure($this->clinic, $dentistica, 'Faceta em porcelana', active: false);
    CatalogInput::price($this->clinic, $this->particular, $this->resina, 15000);
    CatalogInput::price($this->clinic, $this->particular, $this->limpeza, 10000);
    CatalogInput::price($this->clinic, $this->particular, $this->inactive, 90000);
    CatalogInput::price($this->clinic, $this->odonto, $this->resina, 9000);
    CatalogInput::price($this->clinic, $this->odonto, $this->clareamento, 40000);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->create = function (array $body = [], ?Uuid $patient = null): TestResponse {
        $response = $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/treatment-plans', $body);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->change = function (array $plan, array $body): TestResponse {
        $response = $this->putJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => $plan['version'], ...$body]);
        $this->clock->advance('PT1M');

        return $response;
    };
    $this->keep = static fn (array $plan): array => array_map(static fn (array $item): array => ['id' => $item['id']], $plan['items']);
    $this->list = fn (): array => $this->getJson("/api/v1/patients/{$this->mariana->value}/treatment-plans")->assertOk()->json('data');
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->permissions = function (Uuid $user, array $without): void {
        ($this->as)($this->maria);
        $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), $without));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
    };
});

test('RN-PLA-010: the budget copies name and price from the Particular; 2 × R$ 150,00 + 1 × R$ 100,00 less R$ 50,00 is a plan of R$ 350,00, and it is audited (CA-PLA-001, RN-PLA-006, RN-PLA-020)', function (): void {
    $response = ($this->create)([
        'notes' => "  Paciente prefere horários pela manhã.\r\nRetorno em 6 meses.  ",
        'discount' => ['kind' => 'amount', 'value' => 5000],
        'items' => [
            ['procedure_id' => $this->resina->value, 'quantity' => 2],
            ['procedure_id' => $this->limpeza->value],
        ],
    ])->assertCreated();
    $plan = $response->json('data');

    expect($plan)->toMatchArray([
        'number' => '2026-001',
        'patient_id' => $this->mariana->value,
        'status' => 'draft',
        'responsible_id' => $this->maria->value,
        'responsible_name' => 'Maria Teles',
        'price_table_id' => $this->particular->value,
        'price_table' => ['id' => $this->particular->value, 'name' => 'Particular', 'active' => true, 'particular' => true],
        'plan_date' => '2026-12-24',
        'notes' => "Paciente prefere horários pela manhã.\nRetorno em 6 meses.",
        'validity_days' => 30,
        'valid_until' => '2027-01-23',
        'expired' => false,
        'discount' => ['kind' => 'amount', 'value' => 5000],
        'subtotal_cents' => 40000,
        'discount_cents' => 5000,
        'total_cents' => 35000,
        'refusal' => null,
        'created_by' => $this->maria->value,
        'created_by_name' => 'Maria Teles',
        'created_at' => '2026-12-24T09:00:00-03:00',
        'may_edit' => true,
        'may_discard' => true,
        'may_execute' => false,
        'may_close' => false,
        'conclusion' => null,
        'version' => 1,
    ])->and(array_map(static fn (array $item): array => array_diff_key($item, ['id' => true]), $plan['items']))->toBe([
        ['procedure_id' => $this->resina->value, 'description' => 'Restauração em resina', 'unit_price_cents' => 15000, 'quantity' => 2, 'total_cents' => 30000, 'teeth' => [], 'region' => null, 'faces' => [], 'status' => 'pending', 'done_units' => 0, 'cancellation' => null, 'executions' => []],
        ['procedure_id' => $this->limpeza->value, 'description' => 'Profilaxia e limpeza', 'unit_price_cents' => 10000, 'quantity' => 1, 'total_cents' => 10000, 'teeth' => [], 'region' => null, 'faces' => [], 'status' => 'pending', 'done_units' => 0, 'cancellation' => null, 'executions' => []],
    ]);

    $audit = ($this->audits)('treatment.plan_created')->sole();
    expect($audit->subject_type)->toBe('treatment.plan')
        ->and($audit->subject_id)->toBe($plan['id'])
        ->and(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'number' => '2026-001', 'responsible_id' => $this->maria->value]);

    expect($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->assertOk()->json('data'))->toEqual($plan)
        ->and(($this->list)())->toEqual([$plan]);
});

test('CA-PLA-006: the number follows the clinic and the year of creation in its time zone; a discarded budget keeps its number', function (): void {
    expect(($this->create)()->json('data.number'))->toBe('2026-001');
    $second = ($this->create)()->json('data');
    $this->deleteJson("/api/v1/treatment-plans/{$second['id']}", ['version' => 1])->assertNoContent();
    expect(($this->create)()->json('data.number'))->toBe('2026-003');

    $this->clock->setTo('2027-01-01T02:30:00+00:00');
    expect(($this->create)()->json('data.number'))->toBe('2026-004');

    $this->clock->setTo('2027-01-01T03:00:00+00:00');
    $first = ($this->create)()->json('data');
    $this->deleteJson("/api/v1/treatment-plans/{$first['id']}", ['version' => 1])->assertNoContent();
    expect(($this->create)()->json('data.number'))->toBe('2027-002');

    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra@clinica.example');
    $patient = AppointmentInput::patient($other['clinic'], 'Juliana Prado');
    CatalogInput::particular($other['clinic']);
    ($this->as)($other['user']);
    expect(($this->create)([], $patient)->json('data.number'))->toBe('2027-001');
});

test('RN-PLA-012: a discount in percent follows the items, rounded to the cent with half a cent up; it never passes the subtotal', function (): void {
    $plan = ($this->create)([
        'discount' => ['kind' => 'percent', 'value' => 1050],
        'items' => [['procedure_id' => $this->resina->value, 'unit_price_cents' => 3333]],
    ])->assertCreated()->json('data');

    expect([$plan['subtotal_cents'], $plan['discount_cents'], $plan['total_cents']])->toBe([3333, 350, 2983]);

    $plan = ($this->change)($plan, [
        'discount' => ['kind' => 'percent', 'value' => 1500],
        'items' => [...($this->keep)($plan), ['procedure_id' => $this->limpeza->value, 'unit_price_cents' => 0]],
    ])->assertOk()->json('data');
    expect([$plan['subtotal_cents'], $plan['discount_cents'], $plan['total_cents']])->toBe([3333, 500, 2833]);

    $plan = ($this->change)($plan, ['discount' => ['kind' => 'percent', 'value' => 10000], 'items' => ($this->keep)($plan)])->assertOk()->json('data');
    expect($plan['total_cents'])->toBe(0);

    $tooMuch = ($this->change)($plan, ['discount' => ['kind' => 'amount', 'value' => 3334], 'items' => ($this->keep)($plan)])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    expect(($this->codes)($tooMuch))->toBe([['DISCOUNT_EXCEEDS_SUBTOTAL', 'discount.value']]);

    $empty = ($this->change)($plan, ['discount' => ['kind' => 'amount', 'value' => 100], 'items' => []])->assertUnprocessable();
    expect(($this->codes)($empty))->toBe([['DISCOUNT_EXCEEDS_SUBTOTAL', 'discount.value']]);

    $invalid = ($this->change)($plan, ['discount' => ['kind' => 'percent', 'value' => 10001], 'items' => ($this->keep)($plan)])->assertUnprocessable();
    $kind = ($this->change)($plan, ['discount' => ['kind' => 'free', 'value' => 10], 'items' => ($this->keep)($plan)])->assertUnprocessable();
    expect(($this->codes)($invalid))->toBe([['DISCOUNT_INVALID', 'discount.value']])
        ->and(($this->codes)($kind))->toBe([['DISCOUNT_INVALID', 'discount.kind']]);

    $none = ($this->change)($plan, ['discount' => null, 'items' => ($this->keep)($plan)])->assertOk()->json('data');
    expect($none['discount'])->toBeNull()->and($none['total_cents'])->toBe(3333);
});

test('CA-PLA-004: an item with tooth 18 and faces O and M is accepted; tooth 19 fails with TOOTH_INVALID; an item without a tooth is accepted (RN-PLA-013)', function (): void {
    $plan = ($this->create)(['items' => [
        ['procedure_id' => $this->resina->value, 'teeth' => [18], 'faces' => ['O', 'm']],
        ['procedure_id' => $this->resina->value, 'teeth' => [55, 11, 11], 'faces' => ['I', 'P', 'v']],
        ['procedure_id' => $this->limpeza->value, 'region' => 'whole_mouth'],
        ['procedure_id' => $this->limpeza->value],
    ]])->assertCreated()->json('data');

    expect(array_map(static fn (array $item): array => [$item['teeth'], $item['region'], $item['faces']], $plan['items']))->toBe([
        [[18], null, ['M', 'O']],
        [[11, 55], null, ['O', 'V', 'L']],
        [[], 'whole_mouth', []],
        [[], null, []],
    ]);

    $broken = ($this->create)(['items' => [
        ['procedure_id' => $this->resina->value, 'teeth' => [19]],
        ['procedure_id' => $this->resina->value, 'teeth' => [56]],
        ['procedure_id' => $this->resina->value, 'teeth' => ['11']],
        ['procedure_id' => $this->resina->value, 'teeth' => [11], 'region' => 'upper_arch'],
        ['procedure_id' => $this->resina->value, 'faces' => ['O']],
        ['procedure_id' => $this->resina->value, 'teeth' => [11], 'faces' => ['X']],
        ['procedure_id' => $this->resina->value, 'region' => 'sextant_7'],
    ]])->assertUnprocessable();

    expect($broken->json('code'))->toBe('VALIDATION_FAILED')
        ->and(($this->codes)($broken))->toBe([
            ['TOOTH_INVALID', 'items.0.teeth'],
            ['TOOTH_INVALID', 'items.1.teeth'],
            ['TOOTH_INVALID', 'items.2.teeth'],
            ['TOOTH_INVALID', 'items.3.region'],
            ['TOOTH_INVALID', 'items.4.faces'],
            ['TOOTH_INVALID', 'items.5.faces'],
            ['TOOTH_INVALID', 'items.6.region'],
        ]);

    $stored = $this->getJson("/api/v1/treatment-plans/{$plan['id']}")->assertOk()->json('data.items');
    expect($stored)->toBe($plan['items']);
});

test('RN-PLA-011: quantity from 1 to 99 and unit price from R$ 0,00; every broken field comes at once (RN-GER-008)', function (): void {
    $plan = ($this->create)(['items' => [['procedure_id' => $this->resina->value, 'quantity' => 99, 'unit_price_cents' => 0, 'description' => '  Resina   no 16 ']]])->assertCreated()->json('data');
    expect($plan['items'][0])->toMatchArray(['quantity' => 99, 'unit_price_cents' => 0, 'total_cents' => 0, 'description' => 'Resina no 16']);

    $broken = ($this->create)([
        'plan_date' => '2026-02-30',
        'validity_days' => 0,
        'notes' => str_repeat('a', 1001),
        'items' => [
            ['procedure_id' => $this->resina->value, 'quantity' => 0, 'unit_price_cents' => -1],
            ['procedure_id' => $this->resina->value, 'quantity' => 100, 'description' => str_repeat('b', 201)],
            [],
            ['procedure_id' => 'abc'],
            ['id' => Uuid::generate($this->clock)->value],
        ],
    ])->assertUnprocessable();

    expect(($this->codes)($broken))->toBe([
        ['PLAN_DATE_INVALID', 'plan_date'],
        ['TEXT_TOO_LONG', 'notes'],
        ['PLAN_VALIDITY_INVALID', 'validity_days'],
        ['PLAN_ITEM_PRICE_INVALID', 'items.0.unit_price_cents'],
        ['PLAN_ITEM_QUANTITY_INVALID', 'items.0.quantity'],
        ['TEXT_TOO_LONG', 'items.1.description'],
        ['PLAN_ITEM_QUANTITY_INVALID', 'items.1.quantity'],
        ['PLAN_ITEM_PROCEDURE_REQUIRED', 'items.2.procedure_id'],
        ['UUID_INVALID', 'items.3.procedure_id'],
        ['PLAN_ITEM_NOT_FOUND', 'items.4.id'],
    ]);

    $ids = ($this->create)(['responsible_id' => 'abc', 'price_table_id' => 'abc', 'plan_date' => 'abc', 'items' => [['procedure_id' => $this->resina->value], ['quantity' => 0, 'unit_price_cents' => -1, 'description' => str_repeat('d', 201), 'teeth' => [19]]]])->assertUnprocessable();
    expect(($this->codes)($ids))->toBe([
        ['UUID_INVALID', 'responsible_id'],
        ['UUID_INVALID', 'price_table_id'],
        ['PLAN_DATE_INVALID', 'plan_date'],
        ['PLAN_ITEM_PROCEDURE_REQUIRED', 'items.1.procedure_id'],
        ['TEXT_TOO_LONG', 'items.1.description'],
        ['PLAN_ITEM_PRICE_INVALID', 'items.1.unit_price_cents'],
        ['PLAN_ITEM_QUANTITY_INVALID', 'items.1.quantity'],
        ['TOOTH_INVALID', 'items.1.teeth'],
    ]);

    $year = ($this->create)(['validity_days' => '365', 'discount' => ['kind' => 'amount', 'value' => '500'], 'items' => [['procedure_id' => $this->resina->value, 'quantity' => '2', 'unit_price_cents' => '1000']]])->assertCreated()->json('data');
    expect([$year['validity_days'], $year['valid_until'], $year['discount']['value'], $year['items'][0]['quantity'], $year['total_cents']])->toBe([365, '2027-12-24', 500, 2, 1500]);

    $huge = ($this->create)(['validity_days' => 366, 'items' => [['procedure_id' => $this->resina->value, 'unit_price_cents' => 1_000_000_000]]])->assertUnprocessable();
    expect(($this->codes)($huge))->toBe([['PLAN_VALIDITY_INVALID', 'validity_days'], ['PLAN_ITEM_PRICE_INVALID', 'items.0.unit_price_cents']]);
});

test('RN-PLA-003: the plan offers only the active procedures with a price in its table, which must be an active table of the clinic', function (): void {
    $broken = ($this->create)(['items' => [
        ['procedure_id' => $this->clareamento->value],
        ['procedure_id' => $this->inactive->value],
    ]])->assertUnprocessable();
    expect(($this->codes)($broken))->toBe([
        ['PLAN_ITEM_PROCEDURE_INVALID', 'items.0.procedure_id'],
        ['PLAN_ITEM_PROCEDURE_INVALID', 'items.1.procedure_id'],
    ]);

    $plan = ($this->create)(['price_table_id' => $this->odonto->value, 'items' => [['procedure_id' => $this->clareamento->value]]])->assertCreated()->json('data');
    expect($plan['price_table']['name'])->toBe('Odonto Saúde')->and($plan['total_cents'])->toBe(40000);

    $this->putJson("/api/v1/price-tables/{$this->odonto->value}", ['version' => 1, 'name' => 'Odonto Saúde', 'active' => false])->assertOk();
    $kept = ($this->change)($plan, ['notes' => 'Mantém a tabela', 'items' => ($this->keep)($plan)])->assertOk()->json('data');
    expect($kept['price_table'])->toBe(['id' => $this->odonto->value, 'name' => 'Odonto Saúde', 'active' => false, 'particular' => false]);

    $inactive = ($this->create)(['price_table_id' => $this->odonto->value, 'items' => [['procedure_id' => $this->resina->value]]])->assertUnprocessable();
    $unknown = ($this->create)(['price_table_id' => Uuid::generate($this->clock)->value])->assertUnprocessable();
    expect(($this->codes)($inactive))->toBe([['PLAN_PRICE_TABLE_INVALID', 'price_table_id']])
        ->and(($this->codes)($unknown))->toBe([['PLAN_PRICE_TABLE_INVALID', 'price_table_id']]);
});

test('RN-PLA-015: a draft takes another table and keeps the values its items copied; a new item copies from the new table, and editing the plan never touches the catalog (RN-PLA-010)', function (): void {
    $plan = ($this->create)(['items' => [['procedure_id' => $this->resina->value, 'description' => 'Resina no 26', 'unit_price_cents' => 14000]]])->assertCreated()->json('data');

    $changed = ($this->change)($plan, [
        'price_table_id' => $this->odonto->value,
        'items' => [
            ['id' => $plan['items'][0]['id'], 'quantity' => 3, 'teeth' => [26]],
            ['procedure_id' => $this->resina->value],
        ],
    ])->assertOk()->json('data');

    expect($changed['price_table_id'])->toBe($this->odonto->value)
        ->and(array_map(static fn (array $item): array => [$item['description'], $item['unit_price_cents'], $item['quantity'], $item['teeth']], $changed['items']))->toBe([
            ['Resina no 26', 14000, 3, [26]],
            ['Restauração em resina', 9000, 1, []],
        ])
        ->and($changed['items'][0]['id'])->toBe($plan['items'][0]['id'])
        ->and($changed['total_cents'])->toBe(51000)
        ->and($changed['version'])->toBe(2)
        ->and($this->getJson("/api/v1/procedures?table_id={$this->particular->value}&q=resina")->json('data.0.price_cents'))->toBe(15000);

    $repeated = ($this->change)($changed, ['items' => [['id' => $plan['items'][0]['id']], ['id' => $plan['items'][0]['id']], ['procedure_id' => $this->resina->value, 'quantity' => 0]]])->assertUnprocessable();
    expect(($this->codes)($repeated))->toBe([['PLAN_ITEM_REPEATED', 'items.1.id'], ['PLAN_ITEM_QUANTITY_INVALID', 'items.2.quantity']]);

    ($this->change)($plan, ['items' => []])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    ($this->change)($plan, ['validity_days' => 0, 'items' => [['quantity' => 0]]])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    expect(json_decode(($this->audits)('treatment.plan_changed')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'total_cents' => 51000])
        ->and($changed['updated_at'])->toBe('2026-12-24T09:01:00-03:00');

    $removed = ($this->change)($changed, ['items' => [['id' => $changed['items'][1]['id']]]])->assertOk()->json('data');
    expect(array_column($removed['items'], 'description'))->toBe(['Restauração em resina'])
        ->and(($this->audits)('treatment.plan_changed'))->toHaveCount(2);
});

test('RN-IAM-026: without plans.change_responsible a Professional is the responsible of the plan they create, and a Collaborator cannot create one (RN-PLA-002)', function (): void {
    ($this->permissions)($this->rui, ['plans.change_responsible']);
    ($this->permissions)($this->joana, ['plans.change_responsible']);

    ($this->as)($this->rui);
    expect(($this->create)()->assertCreated()->json('data.responsible_id'))->toBe($this->rui->value);
    ($this->create)(['responsible_id' => $this->rui->value])->assertCreated();
    ($this->create)(['responsible_id' => $this->maria->value])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.change_responsible');

    ($this->as)($this->joana);
    ($this->create)()->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.change_responsible');
    ($this->create)(['responsible_id' => $this->rui->value])->assertForbidden();
});

test('RN-PLA-002: with plans.change_responsible the reception chooses any active Professional, and must choose one', function (): void {
    ($this->as)($this->joana);

    $required = ($this->create)()->assertUnprocessable();
    $collaborator = ($this->create)(['responsible_id' => $this->joana->value])->assertUnprocessable();
    expect(($this->codes)($required))->toBe([['PLAN_RESPONSIBLE_REQUIRED', 'responsible_id']])
        ->and(($this->codes)($collaborator))->toBe([['PLAN_RESPONSIBLE_INVALID', 'responsible_id']]);

    $plan = ($this->create)(['responsible_id' => $this->rui->value])->assertCreated()->json('data');
    expect($plan)->toMatchArray(['responsible_id' => $this->rui->value, 'responsible_name' => 'Rui Almeida', 'created_by' => $this->joana->value]);
});

test('RN-PLA-032: changing the responsible needs plans.change_responsible and is audited', function (): void {
    $plan = ($this->create)()->json('data');

    $changed = ($this->change)($plan, ['responsible_id' => $this->rui->value])->assertOk()->json('data');
    expect($changed['responsible_id'])->toBe($this->rui->value);

    $audit = ($this->audits)('treatment.plan_responsible_changed')->sole();
    expect(json_decode($audit->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'from' => $this->maria->value, 'to' => $this->rui->value]);

    ($this->permissions)($this->rui, ['plans.change_responsible']);
    ($this->as)($this->rui);
    ($this->change)($changed, ['responsible_id' => $this->maria->value])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.change_responsible');
    $same = ($this->change)($changed, ['responsible_id' => $this->rui->value, 'notes' => 'Sem troca'])->assertOk()->json('data');
    expect(($this->audits)('treatment.plan_responsible_changed'))->toHaveCount(1);

    ($this->permissions)($this->joana, ['plans.change_responsible']);
    ($this->as)($this->joana);
    $kept = ($this->change)($same, ['responsible_id' => $this->rui->value, 'notes' => 'Recepção ajusta'])->assertOk()->json('data');
    ($this->as)($this->maria);
    $omitted = ($this->change)($kept, ['notes' => 'Titular ajusta'])->assertOk()->json('data');
    expect($omitted['responsible_id'])->toBe($this->rui->value);
});

test('RN-IAM-025: the responsible edits, refuses and discards their plan without plans.edit_any or plans.delete_any, as long as they have plans.view (RN-PLA-031, RN-PLA-040)', function (): void {
    $mine = ($this->create)(['responsible_id' => $this->rui->value])->json('data');
    $other = ($this->create)()->json('data');
    ($this->permissions)($this->rui, ['plans.edit_any', 'plans.delete_any']);
    ($this->as)($this->rui);

    $list = ($this->list)();
    expect(array_map(static fn (array $plan): array => [$plan['number'], $plan['may_edit'], $plan['may_discard']], $list))->toBe([
        ['2026-002', false, false],
        ['2026-001', true, true],
    ]);

    $mine = ($this->change)($mine, ['notes' => 'Ajuste do responsável'])->assertOk()->json('data');
    ($this->change)($other, ['notes' => 'Ajuste de outro'])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.edit_any');
    $this->postJson("/api/v1/treatment-plans/{$other['id']}/refusal", ['version' => 1])->assertForbidden();
    $this->deleteJson("/api/v1/treatment-plans/{$other['id']}", ['version' => 1])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.delete_any');
    $this->deleteJson("/api/v1/treatment-plans/{$mine['id']}", ['version' => $mine['version']])->assertNoContent();

    ($this->permissions)($this->rui, ['plans.edit_any', 'plans.delete_any', 'plans.view']);
    ($this->as)($this->maria);
    $again = ($this->create)(['responsible_id' => $this->rui->value])->json('data');
    ($this->as)($this->rui);
    ($this->change)($again, ['notes' => 'Sem ver planos'])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.edit_any');
});

test('RN-PLA-024: the patient\'s refusal, with an optional reason, closes the budget; it stays in the list with its values and changes no more', function (): void {
    $plan = ($this->create)(['items' => [['procedure_id' => $this->resina->value]]])->json('data');

    $refused = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/refusal", ['version' => 1, 'reason' => "  Achou caro.\r\nVai pensar.  "])->assertOk()->json('data');
    expect($refused)->toMatchArray([
        'status' => 'refused',
        'total_cents' => 15000,
        'refusal' => ['reason' => "Achou caro.\nVai pensar.", 'by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T09:01:00-03:00'],
        'may_edit' => false,
        'may_discard' => false,
        'expired' => false,
        'version' => 2,
    ])->and(($this->list)())->toEqual([$refused]);

    ($this->change)($refused, ['notes' => 'Depois'])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_DRAFT');
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/refusal", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_DRAFT');
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/refusal", ['version' => 1, 'reason' => str_repeat('a', 501)])->assertConflict();
    $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_DRAFT');
    expect(json_decode(($this->audits)('treatment.plan_refused')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'number' => '2026-001']);

    $silent = ($this->create)()->json('data');
    $long = $this->postJson("/api/v1/treatment-plans/{$silent['id']}/refusal", ['version' => 1, 'reason' => str_repeat('a', 501)])->assertUnprocessable();
    expect(($this->codes)($long))->toBe([['TEXT_TOO_LONG', 'reason']]);
    expect($this->postJson("/api/v1/treatment-plans/{$silent['id']}/refusal", ['version' => 1, 'reason' => ' '])->assertOk()->json('data.refusal.reason'))->toBeNull();
});

test('RN-PLA-040: a discarded budget leaves the list and is no longer found; the discard is audited (RN-PLA-025)', function (): void {
    $plan = ($this->create)()->json('data');

    $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => 2])->assertConflict();
    $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => 1])->assertNoContent();

    expect(($this->list)())->toBe([]);
    $this->getJson("/api/v1/treatment-plans/{$plan['id']}")->assertNotFound()->assertJsonPath('code', 'PLAN_NOT_FOUND');
    $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => 2])->assertNotFound();
    expect(json_decode(($this->audits)('treatment.plan_discarded')->sole()->metadata, true))->toEqual(['patient_id' => $this->mariana->value, 'number' => '2026-001']);
});

test('RN-PLA-026: a draft past its validity is marked expired and may still change; the date and validity are kept when left out', function (): void {
    $plan = ($this->create)(['plan_date' => '2026-12-01', 'validity_days' => 22])->assertCreated()->json('data');
    expect($plan)->toMatchArray(['plan_date' => '2026-12-01', 'valid_until' => '2026-12-23', 'expired' => true]);

    $changed = ($this->change)($plan, ['notes' => 'Ainda vale'])->assertOk()->json('data');
    expect($changed)->toMatchArray(['plan_date' => '2026-12-01', 'validity_days' => 22, 'expired' => true]);

    $today = ($this->change)($changed, ['validity_days' => 23])->assertOk()->json('data');
    expect($today)->toMatchArray(['valid_until' => '2026-12-24', 'expired' => false]);
});

test('RN-PLA-001: the plan belongs to an active patient of the clinic; a removed patient\'s plans answer 404', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Paciente Removida');
    $plan = ($this->create)([], $removed)->assertCreated()->json('data');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();

    $this->getJson("/api/v1/treatment-plans/{$plan['id']}")->assertNotFound()->assertJsonPath('code', 'PLAN_NOT_FOUND');
    $this->getJson("/api/v1/patients/{$removed->value}/treatment-plans")->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
    ($this->create)([], $removed)->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');
});

test('RN-PLA-005: without plans.view there is no list nor plan; without plans.create there is no budget', function (): void {
    $plan = ($this->create)()->json('data');
    ($this->permissions)($this->joana, ['plans.view', 'plans.create']);
    ($this->as)($this->joana);

    $this->getJson("/api/v1/patients/{$this->mariana->value}/treatment-plans")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.view');
    $this->getJson("/api/v1/treatment-plans/{$plan['id']}")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.view');
    ($this->create)(['responsible_id' => $this->rui->value])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.create');
});

test('RN-GER-008: a body of the wrong shape is refused before the rules, each field named', function (): void {
    $wrong = ($this->create)([
        'responsible_id' => ['x'], 'price_table_id' => 1, 'plan_date' => ['x'], 'notes' => ['x'], 'validity_days' => 'dez',
        'discount' => ['kind' => ['x'], 'value' => 'muito'],
        'items' => [['id' => ['x'], 'procedure_id' => 2, 'description' => ['x'], 'unit_price_cents' => 'caro', 'quantity' => 'dois', 'teeth' => 'onze', 'region' => ['x'], 'faces' => 'M'], 'texto'],
    ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(array_map(static fn (array $v): array => [$v['code'], $v['field']], $wrong->json('violations')))->toEqualCanonicalizing([
        ['STRING', 'responsible_id'], ['STRING', 'price_table_id'], ['STRING', 'plan_date'], ['STRING', 'notes'], ['INTEGER', 'validity_days'],
        ['STRING', 'discount.kind'], ['INTEGER', 'discount.value'], ['ARRAY', 'items.1'],
        ['STRING', 'items.0.id'], ['STRING', 'items.0.procedure_id'], ['STRING', 'items.0.description'], ['INTEGER', 'items.0.unit_price_cents'],
        ['INTEGER', 'items.0.quantity'], ['ARRAY', 'items.0.teeth'], ['STRING', 'items.0.region'], ['ARRAY', 'items.0.faces'],
    ]);

    $long = ($this->create)([
        'responsible_id' => str_repeat('a', 101), 'price_table_id' => str_repeat('a', 101), 'plan_date' => str_repeat('1', 31), 'notes' => str_repeat('n', 5001),
        'discount' => ['kind' => str_repeat('k', 31)],
        'items' => [['id' => str_repeat('a', 101), 'procedure_id' => str_repeat('a', 101), 'description' => str_repeat('d', 2001), 'teeth' => array_fill(0, 53, 11), 'region' => str_repeat('r', 31), 'faces' => array_fill(0, 11, 'M')]],
    ])->assertUnprocessable();
    expect(array_map(static fn (array $v): array => [$v['code'], $v['field']], $long->json('violations')))->toEqualCanonicalizing([
        ['MAX', 'responsible_id'], ['MAX', 'price_table_id'], ['MAX', 'plan_date'], ['MAX', 'notes'], ['MAX', 'discount.kind'],
        ['MAX', 'items.0.id'], ['MAX', 'items.0.procedure_id'], ['MAX', 'items.0.description'], ['MAX', 'items.0.teeth'], ['MAX', 'items.0.region'], ['MAX', 'items.0.faces'],
    ]);

    expect(($this->codes)(($this->create)(['items' => 'resina'])->assertUnprocessable()))->toBe([['ARRAY', 'items']])
        ->and(($this->codes)(($this->create)(['discount' => 'muito'])->assertUnprocessable()))->toBe([['ARRAY', 'discount']])
        ->and(($this->codes)(($this->create)(['items' => array_fill(0, 201, [])])->assertUnprocessable()))->toBe([['MAX', 'items']]);

    $nulls = ($this->create)([
        'responsible_id' => null, 'price_table_id' => null, 'plan_date' => null, 'notes' => null, 'validity_days' => null, 'discount' => null,
        'items' => [['id' => null, 'procedure_id' => $this->resina->value, 'description' => null, 'unit_price_cents' => null, 'quantity' => null, 'teeth' => null, 'region' => null, 'faces' => null]],
    ])->assertCreated()->json('data');
    expect($nulls['items'][0]['description'])->toBe('Restauração em resina');
    ($this->create)(['discount' => ['kind' => null, 'value' => null]])->assertCreated();
    ($this->change)($nulls, ['version' => 'um'])->assertUnprocessable()->assertJsonPath('violations.0.field', 'version');
    $this->deleteJson("/api/v1/treatment-plans/{$nulls['id']}", ['version' => 'um'])->assertUnprocessable();
    $this->postJson("/api/v1/treatment-plans/{$nulls['id']}/refusal", ['version' => 1, 'reason' => ['x']])->assertUnprocessable()->assertJsonPath('violations.0.field', 'reason');
    $this->postJson("/api/v1/treatment-plans/{$nulls['id']}/refusal", ['version' => 1, 'reason' => str_repeat('r', 5001)])->assertUnprocessable()->assertJsonPath('violations.0.code', 'MAX');
});
