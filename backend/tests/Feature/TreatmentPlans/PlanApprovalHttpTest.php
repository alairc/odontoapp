<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Receivables\Application\Accounts\InstallmentsView;
use OdontoApp\Receivables\Application\Accounts\OpenPlanAccount;
use OdontoApp\Receivables\Application\Accounts\ShowPlanInstallments;
use OdontoApp\Receivables\Application\Schedules\InstallmentScheduler;
use OdontoApp\Receivables\Infrastructure\Persistence\PostgresPlanAccountRepository;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\TreatmentPlans\Application\Plans\ApprovePlan;
use OdontoApp\TreatmentPlans\Application\Plans\ProposeInstallments;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ApprovalRequest;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\ProposalRequest;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Patients\RemovedDebtor;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Approval and installments (PRD-006 §2.3 and §3.1, TP-2). Today is Thursday,
 * 2026-12-24, 09:00 in São Paulo. Maria Teles is the titular and a
 * Professional; Rui Almeida is a Professional; Juliana Prado is at the
 * reception. Mariana Lopes is the patient. The relay delivers
 * treatment_plans.plan_approved.v1 at once (sync queue).
 */

mutates(
    ApprovePlan::class,
    ProposeInstallments::class,
    ApprovalRequest::class,
    ProposalRequest::class,
    InstallmentScheduler::class,
    OpenPlanAccount::class,
    ShowPlanInstallments::class,
    InstallmentsView::class,
    PostgresPlanAccountRepository::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->juliana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);

    $particular = CatalogInput::particular($this->clinic);
    $group = CatalogInput::group($this->clinic, 'Dentística');
    $this->limpeza = CatalogInput::procedure($this->clinic, $group, 'Profilaxia e limpeza');
    $this->resina = CatalogInput::procedure($this->clinic, $group, 'Restauração em resina');
    CatalogInput::price($this->clinic, $particular, $this->limpeza, 10000);
    CatalogInput::price($this->clinic, $particular, $this->resina, 15000);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);
    $this->create = fn (array $body = [], ?Uuid $patient = null): array => $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/treatment-plans', [
        'items' => [['procedure_id' => $this->limpeza->value]],
        ...$body,
    ])->assertCreated()->json('data');
    $this->approve = function (array $plan, array $body = []): TestResponse {
        $response = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', 'installments_count' => 3, ...$body]);
        $this->clock->advance('PT1M');
        app(OutboxRelay::class)->relay(100);

        return $response;
    };
    $this->installments = fn (array $plan): TestResponse => $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installments");
    $this->lines = static fn (array $account): array => array_map(static fn (array $i): array => [$i['number'], $i['amount_cents'], $i['due_date'], $i['payment_method']], $account['installments']);
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->permissions = function (Uuid $user, array $without): void {
        ($this->as)($this->maria);
        $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), $without));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
    };
});

test('RN-PLA-021: approving fixes the plan, publishes the event and opens the installments: R$ 100,00 in 3 is R$ 33,34 + R$ 33,33 + R$ 33,33, monthly from today (CA-FIN-001, RN-FIN-001, RN-FIN-002)', function (): void {
    $plan = ($this->create)();

    $approved = ($this->approve)($plan)->assertOk()->json('data');
    expect($approved)->toMatchArray([
        'status' => 'approved',
        'total_cents' => 10000,
        'approval' => ['by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T09:00:00-03:00', 'payment_method' => 'pix', 'installments_count' => 3, 'down_payment' => false],
        'may_edit' => false,
        'may_discard' => false,
        'expired' => false,
        'version' => 2,
    ])->and($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data'))->toEqual($approved);

    $account = ($this->installments)($plan)->assertOk()->json('data');
    expect($account)->toMatchArray(['plan_id' => $plan['id'], 'number' => '2026-001', 'total_cents' => 10000, 'paid_cents' => 0, 'open_cents' => 10000, 'approved_on' => '2026-12-24'])
        ->and(($this->lines)($account))->toBe([
            [1, 3334, '2026-12-24', 'pix'],
            [2, 3333, '2027-01-24', 'pix'],
            [3, 3333, '2027-02-24', 'pix'],
        ])
        ->and($account['installments'][0])->toMatchArray(['paid_cents' => 0, 'balance_cents' => 3334, 'status' => 'open', 'overdue' => false, 'invoice_issued' => false, 'payments' => []]);

    $event = InTenant::run($this->clinic, static fn () => DB::table('shared.outbox_messages')->where('event_name', 'treatment_plans.plan_approved.v1')->sole());
    expect(json_decode($event->payload, true))->toMatchArray([
        'plan_id' => $plan['id'],
        'patient_id' => $this->mariana->value,
        'number' => '2026-001',
        'responsible_id' => $this->maria->value,
        'price_table_id' => $plan['price_table_id'],
        'total_cents' => 10000,
        'approved_on' => '2026-12-24',
        'approved_by' => $this->maria->value,
        'payment_method' => 'pix',
        'down_payment' => false,
    ]);
    expect(json_decode(($this->audits)('treatment.plan_approved')->sole()->metadata, true))->toEqual([
        'patient_id' => $this->mariana->value, 'number' => '2026-001', 'total_cents' => 10000, 'installments_count' => 3, 'down_payment' => false,
    ]);

    $this->putJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => 2, 'notes' => 'Depois'])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_DRAFT');
    ($this->approve)($approved)->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_DRAFT');
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/refusal", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_DRAFT');
    $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'PLAN_APPROVED_CANNOT_BE_DELETED');
});

test('CA-FIN-003: a first due date on 01-31 falls due on 02-28 and 03-31; another first due date and method are kept (RN-FIN-002)', function (): void {
    $account = ($this->installments)(($this->create)(['items' => [['procedure_id' => $this->resina->value, 'quantity' => 2]]]));
    $account->assertNotFound()->assertJsonPath('code', 'PLAN_INSTALLMENTS_NOT_FOUND');

    $plan = ($this->create)(['items' => [['procedure_id' => $this->resina->value, 'quantity' => 2]]]);
    ($this->approve)($plan, ['first_due_date' => '2027-01-31', 'payment_method' => 'boleto'])->assertOk();

    expect(($this->lines)(($this->installments)($plan)->json('data')))->toBe([
        [1, 10000, '2027-01-31', 'boleto'],
        [2, 10000, '2027-02-28', 'boleto'],
        [3, 10000, '2027-03-31', 'boleto'],
    ]);
});

test('CA-FIN-002: installments as typed must sum the plan exactly: R$ 99,99 for a plan of R$ 100,00 fails with INSTALLMENTS_TOTAL_MISMATCH (RN-FIN-003)', function (): void {
    $plan = ($this->create)();

    $short = ($this->approve)($plan, ['installments' => [
        ['amount_cents' => 5000, 'due_date' => '2027-01-10'],
        ['amount_cents' => 4999, 'due_date' => '2027-02-10'],
    ]])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    expect(($this->codes)($short))->toBe([['INSTALLMENTS_TOTAL_MISMATCH', 'installments']]);
    ($this->installments)($plan)->assertNotFound();

    ($this->approve)($plan, ['installments_count' => null, 'installments' => [
        ['amount_cents' => 6000, 'due_date' => '2027-01-10', 'payment_method' => 'credit_card'],
        ['amount_cents' => 4000, 'due_date' => '2027-01-05'],
    ]])->assertOk()->assertJsonPath('data.approval.installments_count', 2);

    expect(($this->lines)(($this->installments)($plan)->json('data')))->toBe([
        [1, 6000, '2027-01-10', 'credit_card'],
        [2, 4000, '2027-01-05', 'pix'],
    ]);
});

test('RN-FIN-005: each installment typed is checked, every broken field at once', function (): void {
    $plan = ($this->create)();

    $broken = ($this->approve)($plan, ['payment_method' => 'fiado', 'installments' => [
        ['amount_cents' => -1, 'due_date' => '2027-02-30', 'payment_method' => 'vale'],
        ['amount_cents' => null, 'due_date' => null],
        ['amount_cents' => 100, 'due_date' => '2027-01-10', 'payment_method' => 'vale'],
        ['amount_cents' => 100, 'due_date' => '10/01/2027', 'payment_method' => 'cash'],
        ['amount_cents' => null, 'due_date' => '2027-01-10', 'payment_method' => 'cash'],
        ['amount_cents' => 100, 'due_date' => '2027-01-10', 'payment_method' => 'cash'],
    ]])->assertUnprocessable();

    expect(($this->codes)($broken))->toEqualCanonicalizing([
        ['PAYMENT_METHOD_INVALID', 'payment_method'],
        ['INSTALLMENT_DUE_DATE_INVALID', 'installments.0.due_date'],
        ['PAYMENT_METHOD_INVALID', 'installments.0.payment_method'],
        ['INSTALLMENT_AMOUNT_REQUIRED', 'installments.1.amount_cents'],
        ['INSTALLMENT_DUE_DATE_REQUIRED', 'installments.1.due_date'],
        ['PAYMENT_METHOD_INVALID', 'installments.2.payment_method'],
        ['INSTALLMENT_DUE_DATE_INVALID', 'installments.3.due_date'],
        ['INSTALLMENT_AMOUNT_REQUIRED', 'installments.4.amount_cents'],
    ]);
    $unpriced = ($this->approve)($plan, ['installments' => [['amount_cents' => 100, 'due_date' => '2027-01-10', 'payment_method' => null]], 'payment_method' => 'vale'])->assertUnprocessable();
    expect(($this->codes)($unpriced))->toBe([['PAYMENT_METHOD_INVALID', 'payment_method']]);

    $negative = ($this->approve)($plan, ['installments' => [
        ['amount_cents' => -100, 'due_date' => '2027-01-10'],
        ['amount_cents' => 10100, 'due_date' => '2027-02-10'],
    ]])->assertUnprocessable();
    expect(($this->codes)($negative))->toBe([['INSTALLMENT_AMOUNT_INVALID', 'installments.0.amount_cents']]);
});

test('CA-FIN-006: 25 installments are refused; 24 work (RN-FIN-006)', function (): void {
    $plan = ($this->create)();

    expect(($this->codes)(($this->approve)($plan, ['installments_count' => 25])->assertUnprocessable()))->toBe([['INSTALLMENTS_COUNT_INVALID', 'installments_count']])
        ->and(($this->codes)(($this->approve)($plan, ['installments_count' => 0])->assertUnprocessable()))->toBe([['INSTALLMENTS_COUNT_INVALID', 'installments_count']]);

    $typed = array_fill(0, 25, ['amount_cents' => 400, 'due_date' => '2027-01-10']);
    expect(($this->codes)(($this->approve)($plan, ['installments' => $typed])->assertUnprocessable()))->toBe([['INSTALLMENTS_COUNT_INVALID', 'installments']])
        ->and(($this->codes)(($this->approve)($plan, ['installments' => []])->assertUnprocessable()))->toEqualCanonicalizing([['INSTALLMENTS_COUNT_INVALID', 'installments'], ['INSTALLMENTS_TOTAL_MISMATCH', 'installments']]);

    ($this->approve)($plan, ['installments_count' => 24])->assertOk();
    $lines = ($this->lines)(($this->installments)($plan)->json('data'));
    expect($lines)->toHaveCount(24)
        ->and($lines[0])->toBe([1, 432, '2026-12-24', 'pix'])
        ->and($lines[23])->toBe([24, 416, '2028-11-24', 'pix'])
        ->and(array_sum(array_column($lines, 1)))->toBe(10000);
});

test('RN-FIN-004: with a down payment the first installment is paid on approval, with payments.manage, and it is audited', function (): void {
    $plan = ($this->create)();

    ($this->approve)($plan, ['down_payment' => true, 'payment_method' => 'cash'])->assertOk()->assertJsonPath('data.approval.down_payment', true);

    $account = ($this->installments)($plan)->json('data');
    $first = $account['installments'][0];
    expect($account)->toMatchArray(['paid_cents' => 3334, 'open_cents' => 6666])
        ->and($first)->toMatchArray(['paid_cents' => 3334, 'balance_cents' => 0, 'status' => 'paid'])
        ->and($first['payments'])->toHaveCount(1)
        ->and($first['payments'][0])->toMatchArray(['amount_cents' => 3334, 'paid_on' => '2026-12-24', 'payment_method' => 'cash'])
        ->and($first['payments'][0])->toMatchArray(['recorded_by' => $this->maria->value, 'recorded_at' => '2026-12-24T09:01:00-03:00', 'reversed' => false, 'reversal' => null])
        ->and($account['installments'][1])->toMatchArray(['paid_cents' => 0, 'status' => 'open', 'payments' => []]);

    $paid = InTenant::run($this->clinic, static fn () => DB::table('shared.outbox_messages')->where('event_name', 'receivables.installment_paid.v1')->sole());
    expect(json_decode($paid->payload, true))->toEqual([
        'payment_id' => $first['payments'][0]['id'],
        'installment_id' => $first['id'],
        'installment_number' => 1,
        'plan_id' => $plan['id'],
        'patient_id' => $this->mariana->value,
        'amount_cents' => 3334,
        'paid_on' => '2026-12-24',
        'payment_method' => 'cash',
        'balance_cents' => 0,
        'plan_open_cents' => 6666,
        'recorded_by' => $this->maria->value,
    ]);

    $audit = ($this->audits)('receivables.down_payment_recorded')->sole();
    expect($audit->actor_id)->toBe($this->maria->value)
        ->and($audit->subject_id)->toBe($first['id'])
        ->and(json_decode($audit->metadata, true))->toEqual(['plan_id' => $plan['id'], 'amount_cents' => 3334, 'payment_method' => 'cash']);

    $zero = ($this->create)();
    $broken = ($this->approve)($zero, ['down_payment' => true, 'installments' => [
        ['amount_cents' => 0, 'due_date' => '2026-12-24'],
        ['amount_cents' => 10000, 'due_date' => '2027-01-24'],
    ]])->assertUnprocessable();
    expect(($this->codes)($broken))->toBe([['DOWN_PAYMENT_INVALID', 'down_payment']]);

    ($this->permissions)($this->juliana, ['payments.manage']);
    ($this->as)($this->juliana);
    ($this->approve)($zero, ['down_payment' => true])->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'payments.manage');
    ($this->approve)($zero)->assertOk();
});

test('RN-FIN-020: an installment not settled is overdue the day after it falls due; a paid one never is', function (): void {
    $plan = ($this->create)();
    ($this->approve)($plan, ['down_payment' => true, 'installments_count' => 2]);

    $this->clock->setTo('2027-01-24 23:59:00');
    expect(array_column(($this->installments)($plan)->json('data.installments'), 'overdue'))->toBe([false, false]);

    $this->clock->setTo('2027-01-25 00:00:00');
    expect(array_column(($this->installments)($plan)->json('data.installments'), 'overdue'))->toBe([false, true]);
});

test('RN-PLA-012: a discount in percent freezes at its amount on approval', function (): void {
    $plan = ($this->create)(['items' => [['procedure_id' => $this->resina->value], ['procedure_id' => $this->limpeza->value]], 'discount' => ['kind' => 'percent', 'value' => 333]]);
    expect($plan['discount_cents'])->toBe(833);

    $approved = ($this->approve)($plan, ['installments_count' => 1])->json('data');
    $stored = InTenant::run($this->clinic, static fn () => DB::table('treatment.plans')->where('plan_id', $plan['id'])->sole());

    expect($approved)->toMatchArray(['discount' => ['kind' => 'percent', 'value' => 333], 'discount_cents' => 833, 'total_cents' => 24167])
        ->and((int) $stored->frozen_discount_cents)->toBe(833)
        ->and(($this->lines)(($this->installments)($plan)->json('data')))->toBe([[1, 24167, '2026-12-24', 'pix']]);
});

test('RN-PLA-004: a plan is approved with at least one item; the terms come at once with what is missing', function (): void {
    $empty = ($this->create)(['items' => []]);

    $broken = ($this->approve)($empty, ['payment_method' => null, 'installments_count' => null, 'first_due_date' => '24/12/2026'])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');
    expect(($this->codes)($broken))->toEqualCanonicalizing([
        ['PLAN_ITEMS_REQUIRED', 'items'],
        ['PAYMENT_METHOD_REQUIRED', 'payment_method'],
        ['INSTALLMENT_DUE_DATE_INVALID', 'first_due_date'],
        ['INSTALLMENTS_COUNT_REQUIRED', 'installments_count'],
    ]);
    expect(($this->codes)(($this->approve)($empty)->assertUnprocessable()))->toBe([['PLAN_ITEMS_REQUIRED', 'items']]);
});

test('RN-FIN-004: a plan of R$ 0,00 is approved and proposed with installments of R$ 0,00, but without a down payment (T-278)', function (): void {
    $free = ($this->create)(['discount' => ['kind' => 'percent', 'value' => 10000]]);
    expect($free['total_cents'])->toBe(0);

    expect($this->getJson("/api/v1/treatment-plans/{$free['id']}/installment-proposal?installments_count=1&payment_method=cash")->assertOk()->json('data.installments.0.amount_cents'))->toBe(0)
        ->and(($this->codes)(($this->approve)($free, ['down_payment' => true, 'installments_count' => 1])->assertUnprocessable()))->toBe([['DOWN_PAYMENT_INVALID', 'down_payment']]);

    ($this->approve)($free, ['installments_count' => 1])->assertOk();
    expect(($this->installments)($free)->json('data'))->toMatchArray(['total_cents' => 0, 'open_cents' => 0])
        ->and(($this->installments)($free)->json('data.installments.0.status'))->toBe('paid');
});

test('RN-PLA-026: an expired budget is still approved', function (): void {
    $plan = ($this->create)(['plan_date' => '2026-11-01', 'validity_days' => 30]);
    expect($plan['expired'])->toBeTrue();

    expect(($this->approve)($plan)->assertOk()->json('data'))->toMatchArray(['status' => 'approved', 'expired' => false]);
});

test('RN-PLA-025: the responsible approves without plans.edit_any; anyone else needs it, and the version they saw', function (): void {
    $mine = ($this->create)(['responsible_id' => $this->rui->value]);
    $other = ($this->create)();
    ($this->permissions)($this->rui, ['plans.edit_any']);
    ($this->as)($this->rui);

    ($this->approve)($other)->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.edit_any');
    ($this->approve)([...$mine, 'version' => 2], ['payment_method' => 'vale'])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
    ($this->approve)($mine)->assertOk()->assertJsonPath('data.approval.by_name', 'Rui Almeida');

    ($this->as)($this->maria);
    $refused = $this->postJson("/api/v1/treatment-plans/{$other['id']}/refusal", ['version' => 1])->json('data');
    ($this->approve)($refused, ['installments_count' => 99])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_DRAFT');
});

test('RN-FIN-001: the proposal splits the plan without storing anything, every broken field at once (RN-FIN-002)', function (): void {
    $plan = ($this->create)();

    $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installment-proposal?installments_count=3&payment_method=debit_card&first_due_date=2027-03-31")
        ->assertOk()
        ->assertExactJson(['data' => ['total_cents' => 10000, 'installments' => [
            ['number' => 1, 'amount_cents' => 3334, 'due_date' => '2027-03-31', 'payment_method' => 'debit_card'],
            ['number' => 2, 'amount_cents' => 3333, 'due_date' => '2027-04-30', 'payment_method' => 'debit_card'],
            ['number' => 3, 'amount_cents' => 3333, 'due_date' => '2027-05-31', 'payment_method' => 'debit_card'],
        ]]]);
    expect($this->getJson("/api/v1/treatment-plans/{$plan['id']}/installment-proposal?installments_count=1&payment_method=pix")->json('data.installments'))
        ->toBe([['number' => 1, 'amount_cents' => 10000, 'due_date' => '2026-12-24', 'payment_method' => 'pix']]);

    $broken = $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installment-proposal?payment_method=vale&first_due_date=2027-13-01")->assertUnprocessable();
    expect(($this->codes)($broken))->toEqualCanonicalizing([
        ['PAYMENT_METHOD_INVALID', 'payment_method'],
        ['INSTALLMENT_DUE_DATE_INVALID', 'first_due_date'],
        ['INSTALLMENTS_COUNT_REQUIRED', 'installments_count'],
    ]);
    expect(($this->codes)($this->getJson("/api/v1/treatment-plans/{$plan['id']}/installment-proposal?installments_count=30&payment_method=pix")->assertUnprocessable()))
        ->toBe([['INSTALLMENTS_COUNT_INVALID', 'installments_count']]);
    expect($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data.status'))->toBe('draft');
});

test('RN-PLA-005: without plans.view there are neither installments nor proposal; a removed patient\'s installments answer 404', function (): void {
    $plan = ($this->create)();
    ($this->approve)($plan)->assertOk();
    $removed = AppointmentInput::patient($this->clinic, 'Paciente Removida');
    $gone = ($this->create)([], $removed);
    ($this->approve)($gone)->assertOk();
    RemovedDebtor::remove($this->clinic, $removed, $this->maria);

    ($this->installments)($gone)->assertNotFound()->assertJsonPath('code', 'PLAN_INSTALLMENTS_NOT_FOUND');
    $this->getJson("/api/v1/treatment-plans/{$gone['id']}/installment-proposal?installments_count=1&payment_method=pix")->assertNotFound()->assertJsonPath('code', 'PLAN_NOT_FOUND');

    ($this->permissions)($this->juliana, ['plans.view']);
    ($this->as)($this->juliana);
    ($this->installments)($plan)->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.view');
    $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installment-proposal?installments_count=1&payment_method=pix")->assertForbidden()->assertJsonPath('reasons.0.missing_permission', 'plans.view');
});

test('RN-GER-008: an approval of the wrong shape is refused before the rules, each field named', function (): void {
    $plan = ($this->create)();

    $wrong = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", [
        'version' => 'um', 'payment_method' => ['x'], 'installments_count' => 'três', 'first_due_date' => 5, 'down_payment' => 'talvez',
        'installments' => [['amount_cents' => 'cem', 'due_date' => ['x'], 'payment_method' => 1], 'texto'],
    ])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_FAILED');

    expect(($this->codes)($wrong))->toEqualCanonicalizing([
        ['INTEGER', 'version'], ['STRING', 'payment_method'], ['INTEGER', 'installments_count'], ['STRING', 'first_due_date'], ['BOOLEAN', 'down_payment'],
        ['ARRAY', 'installments.1'], ['INTEGER', 'installments.0.amount_cents'], ['STRING', 'installments.0.due_date'], ['STRING', 'installments.0.payment_method'],
    ]);
    expect(($this->codes)($this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", [])->assertUnprocessable()))->toBe([['REQUIRED', 'version']]);

    $long = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", [
        'version' => 1, 'payment_method' => str_repeat('p', 31), 'first_due_date' => str_repeat('1', 31),
        'installments' => [['due_date' => str_repeat('1', 31), 'payment_method' => str_repeat('p', 31)]],
    ])->assertUnprocessable();
    expect(($this->codes)($long))->toEqualCanonicalizing([['MAX', 'payment_method'], ['MAX', 'first_due_date'], ['MAX', 'installments.0.due_date'], ['MAX', 'installments.0.payment_method']])
        ->and(($this->codes)($this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => 0])->assertUnprocessable()))->toBe([['MIN', 'version']])
        ->and(($this->codes)($this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => 1, 'installments' => 'duas'])->assertUnprocessable()))->toBe([['ARRAY', 'installments']])
        ->and(($this->codes)($this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => 1, 'installments' => array_fill(0, 101, [])])->assertUnprocessable()))->toBe([['MAX', 'installments']]);

    $proposal = $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installment-proposal?installments_count=três&first_due_date=".str_repeat('1', 31).'&payment_method[]=pix')->assertUnprocessable();
    expect(($this->codes)($proposal))->toEqualCanonicalizing([['INTEGER', 'installments_count'], ['MAX', 'first_due_date'], ['STRING', 'payment_method']])
        ->and(($this->codes)($this->getJson("/api/v1/treatment-plans/{$plan['id']}/installment-proposal?first_due_date[]=x&payment_method=".str_repeat('p', 31))->assertUnprocessable()))->toEqualCanonicalizing([['STRING', 'first_due_date'], ['MAX', 'payment_method']]);

    $nulls = ['version' => 1, 'payment_method' => 'pix', 'installments_count' => null, 'first_due_date' => null, 'installments' => [
        ['amount_cents' => 4000, 'due_date' => '2027-01-10', 'payment_method' => null],
        ['amount_cents' => 6000, 'due_date' => '2027-02-10', 'payment_method' => null],
    ]];
    expect($this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", [...$nulls, 'installments' => [[...$nulls['installments'][0], 'amount_cents' => '4000'], $nulls['installments'][1]]])->assertOk()->json('data.approval.installments_count'))->toBe(2);
    $other = ($this->create)();
    ($this->approve)($other, ['installments_count' => '2', 'installments' => null])->assertOk()->assertJsonPath('data.approval.installments_count', 2);
});
