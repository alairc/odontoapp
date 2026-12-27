<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Receivables\Application\Accounts\CancelPlanAccount;
use OdontoApp\Receivables\Application\Accounts\PlanAccountsReader;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\ValueObject\AccountCancellation;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use OdontoApp\TreatmentPlans\Application\Plans\CancelPlan;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanRefund;
use OdontoApp\TreatmentPlans\Interfaces\Http\Requests\CancellationRequest;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Receivables\StoredAccount;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Cancellation of an approved plan with refund and retention (RN-PLA-040,
 * RN-PLA-041, TP-4). Today is Thursday, 2026-12-24, 09:00 in São Paulo.
 * Maria Teles is the titular, a Professional and the responsible; Rui
 * Almeida is a Professional. Mariana Lopes is the patient. The relay
 * delivers the events at once.
 */

mutates(
    CancelPlan::class,
    CancellationRequest::class,
    PlanRefund::class,
    CancelPlanAccount::class,
    PlanAccountsReader::class,
    AccountCancellation::class,
    PlanAccount::class,
    Installment::class,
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
    $group = CatalogInput::group($this->clinic, 'Prótese');
    $this->coroa = CatalogInput::procedure($this->clinic, $group, 'Coroa em porcelana');
    CatalogInput::price($this->clinic, $particular, $this->coroa, 82304);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);

    /* R$ 823,04 in 2 installments of R$ 411,52 by PIX unless told otherwise; returns the plan. */
    $this->approved = function (array $approval = [], bool $relay = true): array {
        $plan = $this->postJson("/api/v1/patients/{$this->mariana->value}/treatment-plans", ['items' => [['procedure_id' => $this->coroa->value]]])->assertCreated()->json('data');
        $plan = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', 'installments_count' => 2, ...$approval])->assertOk()->json('data');

        if ($relay) {
            app(OutboxRelay::class)->relay(100);
        }

        return $plan;
    };
    $this->installments = fn (array $plan): array => $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installments")->assertOk()->json('data');
    $this->pay = fn (array $plan, int $number, int $cents): TestResponse => $this->postJson(
        "/api/v1/treatment-plans/{$plan['id']}/installments/".($this->installments)($plan)['installments'][$number - 1]['id'].'/payments',
        ['paid_on' => '2026-12-24', 'payment_method' => 'pix', 'amount_cents' => $cents],
    );
    $this->cancel = function (array $plan, array $body): TestResponse {
        $response = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/cancellation", ['version' => $plan['version'], ...$body]);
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

test('CA-PLA-005: with R$ 411,52 paid, refunding R$ 211,52 and retaining R$ 200,00 needs the retention reason; with it the plan is cancelled and both amounts are recorded (RN-PLA-041)', function (): void {
    $plan = ($this->approved)();
    ($this->pay)($plan, 1, 41152)->assertCreated();
    $body = ['reason' => 'Paciente desistiu do tratamento.', 'refund_cents' => 21152, 'refunded_on' => '2026-12-23', 'refund_method' => 'transfer', 'retained_cents' => 20000];

    $response = ($this->cancel)($plan, [...$body, 'reason' => null])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['REASON_REQUIRED', 'reason'], ['REASON_REQUIRED', 'retention_reason']]);

    $this->clock->advance('PT5M');
    $cancelled = ($this->cancel)($plan, [...$body, 'retention_reason' => ' Coroa já confeccionada pelo laboratório. '])->assertOk()->json('data');
    expect($cancelled)->toMatchArray([
        'status' => 'cancelled',
        'cancellation' => [
            'reason' => 'Paciente desistiu do tratamento.',
            'by' => $this->maria->value,
            'by_name' => 'Maria Teles',
            'at' => '2026-12-24T09:05:00-03:00',
            'refund_cents' => 21152,
            'refunded_on' => '2026-12-23',
            'refund_method' => 'transfer',
            'retained_cents' => 20000,
            'retention_reason' => 'Coroa já confeccionada pelo laboratório.',
        ],
        'conclusion' => null,
        'total_cents' => 82304,
        'may_cancel' => false,
        'may_execute' => false,
        'may_close' => false,
        'version' => 3,
    ])->and($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data'))->toEqual($cancelled);

    expect(($this->outbox)('treatment_plans.plan_cancelled.v1'))->toEqual([[
        'plan_id' => $plan['id'],
        'patient_id' => $this->mariana->value,
        'number' => '2026-001',
        'cancelled_on' => '2026-12-24',
        'cancelled_by' => $this->maria->value,
        'paid_cents' => 41152,
        'refund_cents' => 21152,
        'retained_cents' => 20000,
    ]])->and(($this->outbox)('treatment_plans.plan_refund_registered.v1'))->toEqual([[
        'plan_id' => $plan['id'],
        'patient_id' => $this->mariana->value,
        'number' => '2026-001',
        'refund_cents' => 21152,
        'refunded_on' => '2026-12-23',
        'payment_method' => 'transfer',
        'registered_by' => $this->maria->value,
    ]]);

    expect(json_decode((string) ($this->audits)('treatment.plan_cancelled')->sole()->metadata, true))->toEqual([
        'patient_id' => $this->mariana->value,
        'number' => '2026-001',
        'reason' => 'Paciente desistiu do tratamento.',
        'paid_cents' => 41152,
        'refund_cents' => 21152,
        'refunded_on' => '2026-12-23',
        'refund_method' => 'transfer',
        'retained_cents' => 20000,
        'retention_reason' => 'Coroa já confeccionada pelo laboratório.',
    ])->and(json_decode((string) ($this->audits)('receivables.account_cancelled')->sole()->metadata, true))->toEqual([
        'patient_id' => $this->mariana->value,
        'cancelled_installments' => '2',
        'paid_cents' => 41152,
        'refund_cents' => 21152,
        'retained_cents' => 20000,
    ]);
});

test('CA-PLA-003: an approved plan is not deleted; cancelling it cancels only the installments not settled, partial ones included, and keeps the payments (RN-PLA-040)', function (): void {
    $plan = ($this->approved)(['installments_count' => 3]);
    ($this->pay)($plan, 1, 27436)->assertCreated();
    ($this->pay)($plan, 2, 5000)->assertCreated();

    $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => 2])->assertUnprocessable()->assertJsonPath('code', 'PLAN_APPROVED_CANNOT_BE_DELETED');
    ($this->cancel)($plan, ['reason' => 'Paciente mudou de cidade.', 'refund_cents' => 32436, 'refunded_on' => '2026-12-24', 'refund_method' => 'pix'])->assertOk();

    $account = ($this->installments)($plan);
    expect($account)->toMatchArray([
        'total_cents' => 82304,
        'paid_cents' => 32436,
        'open_cents' => 0,
        'overdue_cents' => 0,
        'settled' => false,
        'cancellation' => ['cancelled_on' => '2026-12-24', 'refund_cents' => 32436, 'retained_cents' => 0],
        'may_manage_payments' => false,
    ])->and(array_map(static fn (array $i): array => [$i['number'], $i['status'], $i['paid_cents'], $i['balance_cents'], count($i['payments'])], $account['installments']))->toBe([
        [1, 'paid', 27436, 0, 1],
        [2, 'cancelled', 5000, 0, 1],
        [3, 'cancelled', 0, 0, 0],
    ]);

    $installment = $account['installments'][2]['id'];
    $payment = $account['installments'][1]['payments'][0]['id'];
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/installments/{$installment}/payments", ['paid_on' => '2026-12-24', 'payment_method' => 'pix', 'amount_cents' => 100])
        ->assertConflict()->assertJsonPath('code', 'ACCOUNT_CANCELLED');
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/payments/{$payment}/reversal", ['reason' => 'Lançado em duplicidade.'])
        ->assertConflict()->assertJsonPath('code', 'ACCOUNT_CANCELLED');
    $this->patchJson("/api/v1/treatment-plans/{$plan['id']}/installments/{$installment}", ['version' => $account['version'], 'due_date' => '2027-06-01'])
        ->assertConflict()->assertJsonPath('code', 'ACCOUNT_CANCELLED');
    $this->putJson("/api/v1/treatment-plans/{$plan['id']}/installments/{$account['installments'][0]['id']}/invoice", ['invoice_issued' => true])->assertOk();

    expect($this->getJson('/api/v1/plan-accounts')->json('data'))->toBe([])
        ->and($this->getJson("/api/v1/patients/{$this->mariana->value}/receivables")->json('data'))->toMatchArray([
            'open_cents' => 0,
            'overdue_cents' => 0,
            'defaulting' => false,
        ])
        ->and($this->getJson("/api/v1/patients/{$this->mariana->value}/receivables")->json('data.plans.0'))->toMatchArray(['open_cents' => 0, 'settled' => false, 'cancelled' => true]);
});

test('RN-PLA-041: refund and retention sum what was paid; a refund has its day, not in the future, and a method of the list, every broken field at once', function (): void {
    $plan = ($this->approved)();
    ($this->pay)($plan, 1, 41152)->assertCreated();

    $response = ($this->cancel)($plan, ['reason' => 'Desistiu', 'refund_cents' => 41151])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['CANCELLATION_TOTAL_MISMATCH', 'refund_cents'], ['DATE_REQUIRED', 'refunded_on'], ['REFUND_METHOD_REQUIRED', 'refund_method']]);

    $response = ($this->cancel)($plan, ['reason' => 'Desistiu', 'refund_cents' => 41152, 'refunded_on' => '2026-12-25', 'refund_method' => 'bitcoin'])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['REFUND_DATE_IN_FUTURE', 'refunded_on'], ['REFUND_METHOD_INVALID', 'refund_method']]);

    $response = ($this->cancel)($plan, ['reason' => 'Desistiu', 'refund_cents' => 41152, 'refunded_on' => '24/12/2026', 'refund_method' => 'cash'])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['DATE_INVALID', 'refunded_on']]);

    $response = ($this->cancel)($plan, ['reason' => 'Desistiu'])->assertUnprocessable();
    expect(($this->codes)($response))->toBe([['CANCELLATION_TOTAL_MISMATCH', 'refund_cents']]);

    ($this->cancel)($plan, ['reason' => 'Desistiu', 'refund_cents' => -1])->assertUnprocessable()->assertJsonPath('violations.0.code', 'MIN');
    ($this->cancel)($plan, ['reason' => 'Desistiu', 'retained_cents' => 'tudo'])->assertUnprocessable()->assertJsonPath('violations.0.code', 'INTEGER');
    ($this->cancel)($plan, ['reason' => 'Desistiu', 'refund_method' => 7])->assertUnprocessable()->assertJsonPath('violations.0.code', 'STRING');

    expect(($this->cancel)($plan, ['reason' => 'Desistiu', 'retained_cents' => 41152, 'retention_reason' => 'Trabalho entregue.', 'refunded_on' => '2026-12-24', 'refund_method' => 'pix'])->assertOk()->json('data.cancellation'))
        ->toMatchArray(['refund_cents' => 0, 'refunded_on' => null, 'refund_method' => null, 'retained_cents' => 41152])
        ->and(($this->outbox)('treatment_plans.plan_refund_registered.v1'))->toBe([]);
});

test('RN-PLA-040: with nothing paid only the reason is asked; a cancelled plan no longer changes', function (): void {
    $plan = ($this->approved)();

    ($this->cancel)($plan, ['reason' => 'Desistiu', 'retained_cents' => 100, 'retention_reason' => 'Taxa'])->assertUnprocessable()->assertJsonPath('violations.0.code', 'CANCELLATION_TOTAL_MISMATCH');
    $cancelled = ($this->cancel)($plan, ['reason' => 'Criado para a paciente errada.'])->assertOk()->json('data');
    expect($cancelled['cancellation'])->toMatchArray(['reason' => 'Criado para a paciente errada.', 'refund_cents' => 0, 'retained_cents' => 0, 'retention_reason' => null])
        ->and(array_column(($this->installments)($plan)['installments'], 'status'))->toBe(['cancelled', 'cancelled']);

    ($this->cancel)($cancelled, ['reason' => 'De novo'])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_APPROVED');
    $this->postJson("/api/v1/treatment-plans/{$plan['id']}/items/{$plan['items'][0]['id']}/executions", ['version' => $cancelled['version']])
        ->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_APPROVED');
    $this->deleteJson("/api/v1/treatment-plans/{$plan['id']}", ['version' => $cancelled['version']])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_DRAFT');

    $draft = $this->postJson("/api/v1/patients/{$this->mariana->value}/treatment-plans", ['items' => [['procedure_id' => $this->coroa->value]]])->json('data');
    expect($draft['may_cancel'])->toBeFalse();
    ($this->cancel)($draft, ['reason' => 'Desistiu'])->assertUnprocessable()->assertJsonPath('code', 'PLAN_NOT_APPROVED');
    ($this->cancel)([...$plan, 'version' => 1], ['reason' => 'Desistiu'])->assertConflict()->assertJsonPath('code', 'VERSION_CONFLICT');
});

test('RN-PLA-040: a concluded plan may be cancelled too; before the installments exist the cancellation waits (PLAN_ACCOUNT_PENDING)', function (): void {
    $pending = ($this->approved)([], relay: false);
    ($this->cancel)($pending, ['reason' => 'Desistiu'])->assertConflict()->assertJsonPath('code', 'PLAN_ACCOUNT_PENDING');
    ($this->cancel)($pending, ['reason' => 'Desistiu'])->assertOk()->assertJsonPath('data.status', 'cancelled');

    $plan = ($this->approved)();
    $plan = $this->postJson("/api/v1/treatment-plans/{$plan['id']}/closure", ['version' => $plan['version'], 'reason' => 'Paciente mudou de cidade.'])->assertOk()->json('data');
    expect($plan['may_cancel'])->toBeTrue();
    expect(($this->cancel)($plan, ['reason' => 'Dívida perdoada.'])->assertOk()->json('data'))->toMatchArray(['status' => 'cancelled', 'conclusion' => null]);
});

test('RN-PLA-040: cancelling is of the responsible or of whoever holds plans.delete_any', function (): void {
    $plan = ($this->approved)();
    ($this->permissions)($this->rui, ['plans.delete_any']);
    ($this->as)($this->rui);

    expect($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data.may_cancel'))->toBeFalse();
    ($this->cancel)($plan, ['reason' => 'Desistiu'])->assertForbidden();

    ($this->permissions)($this->rui, []);
    ($this->as)($this->rui);
    expect($this->getJson("/api/v1/treatment-plans/{$plan['id']}")->json('data.may_cancel'))->toBeTrue();
    ($this->cancel)($plan, ['reason' => 'Desistiu'])->assertOk();
});

test('RN-PLA-040: the cancellation reaches the account once; without the account the message fails to be tried again (rule 6)', function (): void {
    $planId = StoredAccount::open($this->clinic, $this->maria);
    $consumer = app(CancelPlanAccount::class);
    $message = fn (Uuid $plan): IntegrationMessage => new IntegrationMessage(Uuid::generate($this->clock), 'treatment_plans.plan_cancelled.v1', $this->clinic, $this->clock->now(), [
        'plan_id' => $plan->value, 'patient_id' => $this->mariana->value, 'number' => '2026-001', 'cancelled_on' => '2026-12-24',
        'cancelled_by' => $this->maria->value, 'paid_cents' => 0, 'refund_cents' => 0, 'retained_cents' => 0,
    ]);

    InTenant::run($this->clinic, static fn () => $consumer->handle($message($planId)));
    InTenant::run($this->clinic, static fn () => $consumer->handle($message($planId)));

    expect(($this->audits)('receivables.account_cancelled'))->toHaveCount(1)
        ->and(StoredAccount::find($this->clinic, $planId)->version())->toBe(2)
        ->and(fn () => InTenant::run($this->clinic, fn () => $consumer->handle($message(Uuid::generate($this->clock)))))->toThrow(UnexpectedValueException::class);
});
