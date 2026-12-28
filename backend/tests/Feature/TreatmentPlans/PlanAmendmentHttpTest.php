<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Receivables\Application\Accounts\AmendPlanAccount;
use OdontoApp\Receivables\Application\Accounts\PlanAccountsReader;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Receivables\Domain\ValueObject\AccountCancellation;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\TreatmentPlans\Application\Plans\AmendPlan;
use OdontoApp\TreatmentPlans\Application\Plans\PlanAmender;
use OdontoApp\TreatmentPlans\Application\Plans\PreviewAmendment;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\AmendmentRequest;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Amendment of an approved plan (RN-PLA-030, RN-PLA-033, TP-4). Today is
 * Thursday, 2026-12-24, 09:00 in São Paulo. Maria Teles is the titular, a
 * Professional and the responsible; Rui Almeida is a Professional. Mariana
 * Lopes is the patient. The relay delivers the events at once.
 */

mutates(
    AmendPlan::class,
    PreviewAmendment::class,
    PlanAmender::class,
    AmendmentRequest::class,
    AmendPlanAccount::class,
    PlanAccountsReader::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->rui = IdentityInput::professionalOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);

    $particular = CatalogInput::particular($this->clinic);
    $group = CatalogInput::group($this->clinic, 'Implantodontia');
    $this->implante = CatalogInput::procedure($this->clinic, $group, 'Implante unitário');
    $this->resina = CatalogInput::procedure($this->clinic, $group, 'Restauração em resina');
    $this->limpeza = CatalogInput::procedure($this->clinic, $group, 'Profilaxia e limpeza');
    $this->semPreco = CatalogInput::procedure($this->clinic, $group, 'Clareamento');
    CatalogInput::price($this->clinic, $particular, $this->implante, 100000);
    CatalogInput::price($this->clinic, $particular, $this->resina, 15000);
    CatalogInput::price($this->clinic, $particular, $this->limpeza, 20000);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);

    /* An approved plan with the items given, by PIX in the installments given; returns the plan. */
    $this->approved = function (array $items, int $installments = 4, array $body = [], bool $relay = true): array {
        $plan = $this->postJson("/api/v1/patients/{$this->mariana->value}/treatment-plans", ['items' => $items, ...$body])->assertCreated()->json('data');
        $plan = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', 'installments_count' => $installments])->assertOk()->json('data');

        if ($relay) {
            app(OutboxRelay::class)->relay(100);
        }

        return $plan;
    };
    $this->installments = fn (array $plan): array => $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installments")->assertOk()->json('data');
    $this->lines = fn (array $plan): array => array_map(static fn (array $i): array => [$i['number'], $i['amount_cents'], $i['due_date'], $i['payment_method'], $i['paid_cents'], $i['status']], ($this->installments)($plan)['installments']);
    $this->pay = fn (array $plan, int $number, int $cents): TestResponse => $this->postJson(
        "/api/v1/treatment-plans/{$plan['id']}/installments/".($this->installments)($plan)['installments'][$number - 1]['id'].'/payments',
        ['paid_on' => '2026-12-24', 'payment_method' => 'pix', 'amount_cents' => $cents],
    )->assertCreated();
    /* The plan's items as they are, as the screen sends them back. */
    $this->kept = static fn (array $plan): array => array_map(static fn (array $item): array => array_intersect_key($item, array_flip(['id', 'description', 'unit_price_cents', 'quantity', 'teeth', 'region', 'faces'])), $plan['items']);
    $this->amend = function (array $plan, array $items, array $body = [], string $path = 'amendments'): TestResponse {
        $response = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/{$path}", ['version' => $plan['version'], 'items' => $items, ...$body]);
        app(OutboxRelay::class)->relay(100);

        return $response;
    };
    $this->codes = static fn (TestResponse $response): array => array_map(static fn (array $v): array => [$v['code'], $v['field']], $response->json('violations'));
    $this->audits = fn (string $action) => InTenant::run($this->clinic, static fn () => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get());
    $this->outbox = fn (string $event) => InTenant::run($this->clinic, static fn () => DB::table('shared.outbox_messages')->where('event_name', $event)->orderBy('occurred_at')->get()
        ->map(static fn (object $row): array => json_decode($row->payload, true))->all());
    $this->permissions = function (Uuid $user, array $without): void {
        ($this->as)($this->maria);
        $keys = array_values(array_diff(app(PermissionCatalog::class)->keys(), $without));
        $this->putJson("/api/v1/users/{$user->value}/permissions", ['permissions' => $keys])->assertNoContent();
    };
});

test('CA-PLA-008: a plan of R$ 1.000,00 with R$ 600,00 paid is not amended to R$ 500,00; to R$ 1.200,00 the R$ 200,00 go to the installments not paid, and the paid ones keep value, date and method (CA-PLA-002, RN-PLA-030)', function (): void {
    $plan = ($this->approved)([['procedure_id' => $this->implante->value]]);
    ($this->pay)($plan, 1, 25000);
    ($this->pay)($plan, 2, 25000);
    ($this->pay)($plan, 3, 10000);
    $before = ($this->lines)($plan);

    $response = ($this->amend)($plan, [[...($this->kept)($plan)[0], 'unit_price_cents' => 50000]])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['AMENDMENT_BELOW_PAID', 'items']]);
    expect(($this->lines)($plan))->toBe($before);

    $items = [...($this->kept)($plan), ['procedure_id' => $this->limpeza->value]];
    $preview = ($this->amend)($plan, $items, [], 'amendment-preview')->assertOk()->json('data');
    expect($preview)->toMatchArray(['previous_total_cents' => 100000, 'total_cents' => 120000, 'paid_cents' => 60000])
        ->and(array_map(static fn (array $i): array => [$i['number'], $i['amount_cents'], $i['paid_cents'], $i['status']], $preview['installments_before']))->toBe([
            [1, 25000, 25000, 'paid'], [2, 25000, 25000, 'paid'], [3, 25000, 10000, 'partially_paid'], [4, 25000, 0, 'open'],
        ])
        ->and(array_map(static fn (array $i): array => [$i['number'], $i['amount_cents'], $i['due_date'], $i['payment_method']], $preview['installments_after']))->toBe([
            [1, 25000, '2026-12-24', 'pix'], [2, 25000, '2027-01-24', 'pix'], [3, 35000, '2027-02-24', 'pix'], [4, 35000, '2027-03-24', 'pix'],
        ])
        ->and(($this->lines)($plan))->toBe($before)
        ->and($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data'))->toMatchArray(['total_cents' => 100000, 'version' => $plan['version']]);

    $this->clock->advance('PT5M');
    $amended = ($this->amend)($plan, $items)->assertCreated()->json('data');
    expect($amended)->toMatchArray(['status' => 'approved', 'subtotal_cents' => 120000, 'total_cents' => 120000, 'version' => $plan['version'] + 1, 'may_amend' => true])
        ->and(array_column($amended['items'], 'description'))->toBe(['Implante unitário', 'Profilaxia e limpeza'])
        ->and($amended['items'][1])->toMatchArray(['status' => 'pending', 'done_units' => 0, 'unit_price_cents' => 20000]);

    expect(($this->lines)($plan))->toBe([
        [1, 25000, '2026-12-24', 'pix', 25000, 'paid'],
        [2, 25000, '2027-01-24', 'pix', 25000, 'paid'],
        [3, 35000, '2027-02-24', 'pix', 10000, 'partially_paid'],
        [4, 35000, '2027-03-24', 'pix', 0, 'open'],
    ])->and(($this->installments)($plan))->toMatchArray(['total_cents' => 120000, 'paid_cents' => 60000, 'open_cents' => 60000]);

    expect(($this->outbox)('treatment_plans.plan_amended.v1'))->toEqual([[
        'plan_id' => $plan['id'],
        'patient_id' => $this->mariana->value,
        'number' => '2026-001',
        'previous_total_cents' => 100000,
        'total_cents' => 120000,
        'amended_on' => '2026-12-24',
        'amended_by' => $this->maria->value,
        'new_installment_due_date' => null,
        'new_installment_payment_method' => null,
    ]])->and(json_decode((string) ($this->audits)('treatment.plan_amended')->sole()->metadata, true))->toEqual([
        'patient_id' => $this->mariana->value,
        'number' => '2026-001',
        'previous_total_cents' => 100000,
        'total_cents' => 120000,
        'items_added' => 1,
        'items_cancelled' => 0,
    ])->and(json_decode((string) ($this->audits)('receivables.account_amended')->sole()->metadata, true))->toEqual([
        'patient_id' => $this->mariana->value,
        'previous_total_cents' => 100000,
        'total_cents' => 120000,
        'paid_cents' => 60000,
        'installments_count' => 4,
    ]);
});

test('RN-PLA-033: a smaller value comes out of the installments not paid from the last one, never below what each received; one left at zero is cancelled; a greater one puts the cents on the first', function (): void {
    $plan = ($this->approved)([['procedure_id' => $this->implante->value]]);
    ($this->pay)($plan, 1, 25000);
    ($this->pay)($plan, 3, 5000);

    $plan = ($this->amend)($plan, [[...($this->kept)($plan)[0], 'unit_price_cents' => 55000]])->assertCreated()->json('data');
    expect(($this->lines)($plan))->toBe([
        [1, 25000, '2026-12-24', 'pix', 25000, 'paid'],
        [2, 25000, '2027-01-24', 'pix', 0, 'open'],
        [3, 5000, '2027-02-24', 'pix', 5000, 'paid'],
        [4, 0, '2027-03-24', 'pix', 0, 'cancelled'],
    ]);

    $plan = ($this->amend)($plan, [[...($this->kept)($plan)[0], 'unit_price_cents' => 55001]])->assertCreated()->json('data');
    expect(array_column(($this->lines)($plan), 1))->toBe([25000, 25001, 5000, 0]);

    $plan = ($this->amend)($plan, [[...($this->kept)($plan)[0], 'unit_price_cents' => 55001], ['procedure_id' => $this->limpeza->value, 'unit_price_cents' => 1]])->assertCreated()->json('data');
    expect(array_column(($this->lines)($plan), 1))->toBe([25000, 25002, 5000, 0])
        ->and(($this->installments)($plan))->toMatchArray(['total_cents' => 55002, 'open_cents' => 25002]);
});

test('RN-PLA-033: with every installment paid, a greater value makes a new installment with the due date chosen and, unless given, the method of the last one', function (): void {
    $plan = ($this->approved)([['procedure_id' => $this->limpeza->value]], 1);
    ($this->pay)($plan, 1, 20000);
    $items = [...($this->kept)($plan), ['procedure_id' => $this->resina->value]];

    $response = ($this->amend)($plan, $items)->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['AMENDMENT_DUE_DATE_REQUIRED', 'new_installment.due_date']]);

    $response = ($this->amend)($plan, $items, ['new_installment' => ['due_date' => '2027-02-30', 'payment_method' => 'ouro']])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['DATE_INVALID', 'new_installment.due_date'], ['PAYMENT_METHOD_INVALID', 'new_installment.payment_method']]);
    ($this->amend)($plan, $items, ['new_installment' => ['due_date' => 20270115]])->assertUnprocessable()->assertJsonPath('violations.0.code', 'STRING');

    $plan = ($this->amend)($plan, $items, ['new_installment' => ['due_date' => '2027-01-15']])->assertCreated()->json('data');
    expect(($this->lines)($plan))->toBe([
        [1, 20000, '2026-12-24', 'pix', 20000, 'paid'],
        [2, 15000, '2027-01-15', 'pix', 0, 'open'],
    ])->and(($this->outbox)('treatment_plans.plan_amended.v1')[0])->toMatchArray(['new_installment_due_date' => '2027-01-15', 'new_installment_payment_method' => null]);

    ($this->pay)($plan, 2, 15000);
    $plan = ($this->amend)($plan, [...($this->kept)($plan), ['procedure_id' => $this->resina->value]], ['new_installment' => ['due_date' => '2027-02-15', 'payment_method' => 'cash']])->assertCreated()->json('data');
    expect(array_slice(($this->lines)($plan), 2))->toBe([[3, 15000, '2027-02-15', 'cash', 0, 'open']]);

    $plan = ($this->amend)($plan, [...($this->kept)($plan), ['procedure_id' => $this->resina->value]], ['new_installment' => ['due_date' => '2027-03-15', 'payment_method' => 'cash']])->assertCreated()->json('data');
    expect(array_slice(($this->lines)($plan), 2))->toBe([[3, 30000, '2027-02-15', 'cash', 0, 'open']])
        ->and(($this->outbox)('treatment_plans.plan_amended.v1')[2])->toMatchArray(['new_installment_due_date' => null, 'new_installment_payment_method' => null]);
});

test('RN-PLA-033: an item with units done only changes its quantity, never below them, and stays in the plan; a pending one left out is cancelled and leaves the value', function (): void {
    $plan = ($this->approved)([['procedure_id' => $this->resina->value, 'quantity' => 3], ['procedure_id' => $this->limpeza->value]], 1);
    $plan = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/items/{$plan['items'][0]['id']}/executions", ['version' => $plan['version']])->assertCreated()->json('data');
    $plan = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/items/{$plan['items'][0]['id']}/executions", ['version' => $plan['version']])->assertCreated()->json('data');
    [$resina, $limpeza] = ($this->kept)($plan);

    $response = ($this->amend)($plan, [$limpeza])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['PLAN_ITEM_EXECUTED', 'items']]);
    $response = ($this->amend)($plan, [[...$resina, 'unit_price_cents' => 14000, 'quantity' => 1], [...$limpeza, 'quantity' => 0]])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['PLAN_ITEM_QUANTITY_INVALID', 'items.1.quantity']]);
    $response = ($this->amend)($plan, [[...$resina, 'unit_price_cents' => 14000], $limpeza])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['PLAN_ITEM_EXECUTED', 'items.0']]);
    $response = ($this->amend)($plan, [[...$resina, 'quantity' => 1], $limpeza])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['QUANTITY_BELOW_DONE', 'items.0.quantity']]);
    $response = ($this->amend)($plan, [$resina, $resina, ['id' => Uuid::generate($this->clock)->value], ['procedure_id' => $this->semPreco->value]])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['PLAN_ITEM_REPEATED', 'items.1.id'], ['PLAN_ITEM_NOT_FOUND', 'items.2.id'], ['PLAN_ITEM_PROCEDURE_INVALID', 'items.3.procedure_id']]);
    ($this->amend)($plan, [])->assertUnprocessable()->assertJsonPath('violations.0.code', 'REQUIRED');

    $this->clock->advance('PT1M');
    $plan = ($this->amend)($plan, [[...$resina, 'quantity' => 2]])->assertCreated()->json('data');
    expect($plan)->toMatchArray(['status' => 'concluded', 'total_cents' => 30000, 'conclusion' => ['reason' => null, 'by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T09:01:00-03:00']])
        ->and($plan['items'][0])->toMatchArray(['status' => 'done', 'quantity' => 2, 'done_units' => 2])
        ->and($plan['items'][1])->toMatchArray(['status' => 'cancelled', 'cancellation' => ['by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T09:01:00-03:00', 'keeps_value' => false]])
        ->and(json_decode((string) ($this->audits)('treatment.plan_amended')->sole()->metadata, true))->toMatchArray(['items_added' => 0, 'items_cancelled' => 1]);

    [$resina, $limpeza] = ($this->kept)($plan);
    $response = ($this->amend)($plan, [$resina, [...$limpeza, 'quantity' => 2]])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['PLAN_ITEM_CANCELLED', 'items.1']]);

    $plan = ($this->amend)($plan, [[...$resina, 'quantity' => 3], $limpeza])->assertCreated()->json('data');
    expect($plan)->toMatchArray(['status' => 'approved', 'total_cents' => 45000, 'conclusion' => null])
        ->and($plan['items'][1]['status'])->toBe('cancelled');
});

test('RN-PLA-012: the discount frozen on approval stays and is never greater than the items after the amendment', function (): void {
    $plan = ($this->approved)([['procedure_id' => $this->resina->value], ['procedure_id' => $this->limpeza->value]], 1, ['discount' => ['kind' => 'percent', 'value' => 5000]]);
    expect($plan)->toMatchArray(['subtotal_cents' => 35000, 'discount_cents' => 17500, 'total_cents' => 17500]);
    [$resina, $limpeza] = ($this->kept)($plan);

    $response = ($this->amend)($plan, [$resina])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['DISCOUNT_EXCEEDS_SUBTOTAL', 'items']]);

    expect(($this->amend)($plan, [$resina, $limpeza, ['procedure_id' => $this->resina->value]])->assertCreated()->json('data'))
        ->toMatchArray(['subtotal_cents' => 50000, 'discount_cents' => 17500, 'total_cents' => 32500]);
});

test('RN-PLA-031: amending is of the responsible or of whoever holds plans.edit_any, only for an approved plan whose installments exist', function (): void {
    $draft = $this->postJson("/api/v1/patients/{$this->mariana->value}/treatment-plans", ['items' => [['procedure_id' => $this->limpeza->value]]])->json('data');
    expect($draft['may_amend'])->toBeFalse();
    ($this->amend)($draft, ($this->kept)($draft))->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_APPROVED');

    $pending = ($this->approved)([['procedure_id' => $this->limpeza->value]], 1, [], relay: false);
    ($this->amend)($pending, ($this->kept)($pending), [], 'amendment-preview')->assertConflict()->assertJsonPath('code', 'PLAN_ACCOUNT_PENDING');

    $plan = ($this->approved)([['procedure_id' => $this->limpeza->value]], 1);
    ($this->amend)([...$plan, 'version' => 1], ($this->kept)($plan))->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');

    ($this->permissions)($this->rui, ['plans.edit_any']);
    ($this->as)($this->rui);
    expect($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data.may_amend'))->toBeFalse();
    ($this->amend)($plan, ($this->kept)($plan))->assertForbidden();
    ($this->amend)($plan, ($this->kept)($plan), [], 'amendment-preview')->assertForbidden();

    ($this->as)($this->maria);
    $cancelled = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/cancellation", ['version' => $plan['version'], 'reason' => 'Desistiu'])->assertOk()->json('data');
    ($this->amend)($cancelled, ($this->kept)($cancelled))->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_APPROVED');
});

test('RN-PLA-030: the amendment reaches the account once; the same value or a cancelled account changes nothing, and without the account the message fails to be tried again (rule 6)', function (): void {
    $planId = StoredAccount::open($this->clinic, $this->maria);
    $consumer = app(AmendPlanAccount::class);
    $message = fn (Uuid $plan, int $total): IntegrationMessage => new IntegrationMessage(Uuid::generate($this->clock), 'treatment_plans.plan_amended.v1', $this->clinic, $this->clock->now(), [
        'plan_id' => $plan->value, 'patient_id' => $this->mariana->value, 'number' => '2026-001', 'previous_total_cents' => 30000, 'total_cents' => $total,
        'amended_on' => '2026-12-24', 'amended_by' => $this->maria->value, 'new_installment_due_date' => null, 'new_installment_payment_method' => null,
    ]);

    InTenant::run($this->clinic, static fn () => $consumer->handle($message($planId, 30000)));
    expect(StoredAccount::find($this->clinic, $planId)->version())->toBe(1);

    InTenant::run($this->clinic, static fn () => $consumer->handle($message($planId, 30300)));
    InTenant::run($this->clinic, static fn () => $consumer->handle($message($planId, 30300)));
    $account = StoredAccount::find($this->clinic, $planId);
    expect($account->version())->toBe(2)
        ->and(array_map(static fn ($i): int => $i->line->amount->cents, $account->installments()))->toBe([10100, 10100, 10100])
        ->and(($this->audits)('receivables.account_amended'))->toHaveCount(1);

    InTenant::run($this->clinic, function () use ($planId): void {
        $accounts = app(PlanAccountRepository::class);
        $stored = $accounts->find($planId);
        $stored?->cancel(new AccountCancellation($this->clock->today(), $this->maria, Money::zero(), Money::zero()));
        $accounts->save($stored);
    });
    InTenant::run($this->clinic, static fn () => $consumer->handle($message($planId, 50000)));
    expect(StoredAccount::find($this->clinic, $planId)->total()->cents)->toBe(30300)
        ->and(fn () => InTenant::run($this->clinic, fn () => $consumer->handle($message(Uuid::generate($this->clock), 1000))))->toThrow(UnexpectedValueException::class);
});
