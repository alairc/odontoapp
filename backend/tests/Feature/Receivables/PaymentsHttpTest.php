<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\PermissionCatalog;
use OdontoApp\Receivables\Application\Accounts\AccountsDesk;
use OdontoApp\Receivables\Application\Accounts\InstallmentsView;
use OdontoApp\Receivables\Application\Accounts\ShowPatientReceivables;
use OdontoApp\Receivables\Application\Payments\InputDates;
use OdontoApp\Receivables\Application\Payments\MarkInvoice;
use OdontoApp\Receivables\Application\Payments\PaymentEvents;
use OdontoApp\Receivables\Application\Payments\RecordPayment;
use OdontoApp\Receivables\Application\Payments\RescheduleInstallment;
use OdontoApp\Receivables\Application\Payments\ReversePayment;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\ValueObject\ReversalReason;
use OdontoApp\Receivables\Interfaces\Http\Requests\PaymentRequest;
use OdontoApp\Receivables\Interfaces\Http\Requests\RescheduleRequest;
use OdontoApp\Receivables\Interfaces\Http\Requests\ReversalRequest;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\OutboxRelay;
use Tests\Support\Catalog\CatalogInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Patients\RemovedDebtor;
use Tests\Support\Scheduling\AppointmentInput;
use Tests\Support\Tenancy\InTenant;

/*
 * Payments, reversals, invoice mark, changes to an installment and what a
 * patient owes (PRD-006 §3.1 to §3.3, TP-3). Plans are approved on Thursday,
 * 2026-12-24, 09:00 in São Paulo. Maria Teles is the titular; Joana Lima is
 * at the reception. Mariana Lopes is the patient.
 */

mutates(
    AccountsDesk::class,
    InstallmentsView::class,
    ShowPatientReceivables::class,
    InputDates::class,
    MarkInvoice::class,
    PaymentEvents::class,
    RecordPayment::class,
    RescheduleInstallment::class,
    ReversePayment::class,
    PlanAccount::class,
    ReversalReason::class,
    PaymentRequest::class,
    RescheduleRequest::class,
    ReversalRequest::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);
    $this->mariana = AppointmentInput::patient($this->clinic);

    $particular = CatalogInput::particular($this->clinic);
    $group = CatalogInput::group($this->clinic, 'Dentística');
    $this->limpeza = CatalogInput::procedure($this->clinic, $group, 'Profilaxia e limpeza');
    CatalogInput::price($this->clinic, $particular, $this->limpeza, 30000);

    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    ($this->as)($this->maria);

    /* An approved plan: R$ 300,00 in 3 by PIX unless told otherwise; returns the installments. */
    $this->approved = function (array $approval = [], ?int $price = null, ?Uuid $patient = null): array {
        $item = ['procedure_id' => $this->limpeza->value, ...($price === null ? [] : ['unit_price_cents' => $price])];
        $plan = $this->postJson('/api/v1/patients/'.($patient ?? $this->mariana)->value.'/treatment-plans', ['items' => [$item]])->assertCreated()->json('data');
        $this->postJson("/api/v1/treatment-plans/{$plan['id']}/approval", ['version' => $plan['version'], 'payment_method' => 'pix', 'installments_count' => 3, ...$approval])->assertOk();
        app(OutboxRelay::class)->relay(100);

        return $this->getJson("/api/v1/treatment-plans/{$plan['id']}/installments")->assertOk()->json('data');
    };
    $this->pay = fn (array $account, int $number, array $body = []): TestResponse => $this->postJson(
        "/api/v1/treatment-plans/{$account['plan_id']}/installments/{$account['installments'][$number - 1]['id']}/payments",
        ['paid_on' => $this->clock->today()->format('Y-m-d'), 'payment_method' => 'pix', 'amount_cents' => 1000, ...$body],
    );
    $this->reverse = fn (array $account, string $payment, array $body = ['reason' => 'Lançado em duplicidade.']): TestResponse => $this->postJson("/api/v1/treatment-plans/{$account['plan_id']}/payments/{$payment}/reversal", $body);
    $this->invoice = fn (array $account, int $number, array $body): TestResponse => $this->putJson("/api/v1/treatment-plans/{$account['plan_id']}/installments/{$account['installments'][$number - 1]['id']}/invoice", $body);
    $this->reschedule = fn (array $account, int $number, array $body): TestResponse => $this->patchJson("/api/v1/treatment-plans/{$account['plan_id']}/installments/{$account['installments'][$number - 1]['id']}", ['version' => $account['version'], ...$body]);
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

test('RN-FIN-013: R$ 200,00 of an installment of R$ 411,52 leaves it partially paid with R$ 211,52; R$ 300,00 is refused and R$ 211,52 settles it (CA-FIN-005)', function (): void {
    $account = ($this->approved)(['installments_count' => 1], 41152);

    $partial = ($this->pay)($account, 1, ['amount_cents' => 20000])->assertCreated()->json('data');
    expect($partial['installments'][0])->toMatchArray(['paid_cents' => 20000, 'balance_cents' => 21152, 'status' => 'partially_paid', 'due_date' => '2026-12-24'])
        ->and($partial)->toMatchArray(['plan_id' => $account['plan_id'], 'patient_id' => $this->mariana->value, 'number' => '2026-001', 'total_cents' => 41152, 'paid_cents' => 20000, 'open_cents' => 21152, 'settled' => false, 'version' => 2])
        ->and($partial['installments'][0]['number'])->toBe(1);

    $refused = ($this->pay)($account, 1, ['amount_cents' => 30000])->assertUnprocessable();
    expect($refused->json('code'))->toBe('VALIDATION_FAILED')
        ->and(($this->codes)($refused))->toBe([['PAYMENT_EXCEEDS_BALANCE', 'amount_cents']]);

    $settled = ($this->pay)($account, 1, ['amount_cents' => '21152', 'payment_method' => 'cash'])->assertCreated()->json('data');
    expect($settled['installments'][0])->toMatchArray(['paid_cents' => 41152, 'balance_cents' => 0, 'status' => 'paid'])
        ->and($settled['installments'][0]['payments'])->toHaveCount(2)
        ->and($settled['installments'][0]['payments'][1])->toMatchArray([
            'amount_cents' => 21152,
            'paid_on' => '2026-12-24',
            'payment_method' => 'cash',
            'recorded_by' => $this->maria->value,
            'recorded_by_name' => 'Maria Teles',
            'recorded_at' => '2026-12-24T09:00:00-03:00',
            'reversed' => false,
            'reversal' => null,
        ])
        ->and($settled)->toMatchArray(['paid_cents' => 41152, 'open_cents' => 0, 'settled' => true, 'version' => 3]);

    ($this->pay)($account, 1, ['amount_cents' => 1])->assertUnprocessable()->assertJsonPath('violations.0.code', 'PAYMENT_EXCEEDS_BALANCE');
});

test('RN-FIN-015: a payment goes out as receivables.installment_paid.v1 and into the audit', function (): void {
    $account = ($this->approved)();
    $data = ($this->pay)($account, 2, ['amount_cents' => 5000, 'payment_method' => 'debit_card'])->assertCreated()->json('data');
    $payment = $data['installments'][1]['payments'][0]['id'];

    expect(($this->outbox)('receivables.installment_paid.v1'))->toEqual([[
        'payment_id' => $payment,
        'installment_id' => $account['installments'][1]['id'],
        'installment_number' => 2,
        'plan_id' => $account['plan_id'],
        'patient_id' => $this->mariana->value,
        'amount_cents' => 5000,
        'paid_on' => '2026-12-24',
        'payment_method' => 'debit_card',
        'balance_cents' => 5000,
        'plan_open_cents' => 25000,
        'recorded_by' => $this->maria->value,
    ]]);

    $audit = ($this->audits)('receivables.payment_recorded')->sole();
    expect($audit->actor_id)->toBe($this->maria->value)
        ->and($audit->subject_type)->toBe('receivables.payment')
        ->and($audit->subject_id)->toBe($payment)
        ->and(json_decode($audit->metadata, true))->toEqual([
            'plan_id' => $account['plan_id'],
            'installment_id' => $account['installments'][1]['id'],
            'installment_number' => 2,
            'amount_cents' => 5000,
            'paid_on' => '2026-12-24',
            'payment_method' => 'debit_card',
        ]);
});

test('RN-FIN-010: the payment date is neither in the future nor before the approval; before the due date is fine (CA-FIN-007)', function (): void {
    $account = ($this->approved)();
    $this->clock->setTo('2026-12-28 10:00:00');

    expect(($this->codes)(($this->pay)($account, 2, ['paid_on' => '2026-12-23'])->assertUnprocessable()))->toBe([['PAYMENT_DATE_BEFORE_APPROVAL', 'paid_on']])
        ->and(($this->codes)(($this->pay)($account, 2, ['paid_on' => '2026-12-29'])->assertUnprocessable()))->toBe([['PAYMENT_DATE_IN_FUTURE', 'paid_on']])
        ->and(($this->codes)(($this->pay)($account, 2, ['paid_on' => '2026-12-29', 'amount_cents' => 0])->assertUnprocessable()))->toBe([['PAYMENT_AMOUNT_INVALID', 'amount_cents'], ['PAYMENT_DATE_IN_FUTURE', 'paid_on']]);

    ($this->pay)($account, 2, ['paid_on' => '2026-12-24'])->assertCreated();
    $data = ($this->pay)($account, 3, ['paid_on' => '2026-12-28'])->assertCreated()->json('data');
    expect($data['installments'][2])->toMatchArray(['due_date' => '2027-02-24', 'paid_cents' => 1000, 'status' => 'partially_paid'])
        ->and($data['installments'][1]['payments'][0]['paid_on'])->toBe('2026-12-24');
});

test('RN-FIN-010: date, method and value are required and checked all at once', function (): void {
    $account = ($this->approved)();

    expect(($this->codes)(($this->pay)($account, 1, ['paid_on' => null, 'payment_method' => null, 'amount_cents' => null])->assertUnprocessable()))->toBe([
        ['DATE_REQUIRED', 'paid_on'],
        ['PAYMENT_METHOD_REQUIRED', 'payment_method'],
        ['PAYMENT_AMOUNT_REQUIRED', 'amount_cents'],
    ])
        ->and(($this->codes)(($this->pay)($account, 1, ['paid_on' => '2026-02-30', 'payment_method' => 'bitcoin'])->assertUnprocessable()))->toBe([
            ['DATE_INVALID', 'paid_on'],
            ['PAYMENT_METHOD_INVALID', 'payment_method'],
        ])
        ->and(($this->pay)($account, 1, ['amount_cents' => 'mil'])->assertUnprocessable()->json('violations.0.field'))->toBe('amount_cents')
        ->and(($this->codes)(($this->pay)($account, 1, ['paid_on' => '24/12/2026'])->assertUnprocessable()))->toBe([['DATE_INVALID', 'paid_on']])
        ->and(($this->codes)(($this->pay)($account, 1, ['amount_cents' => -100])->assertUnprocessable()))->toBe([['PAYMENT_AMOUNT_INVALID', 'amount_cents']])
        ->and(($this->codes)(($this->pay)($account, 1, ['paid_on' => str_repeat('1', 31), 'payment_method' => str_repeat('p', 31), 'amount_cents' => 'mil'])->assertUnprocessable()))->toEqualCanonicalizing([
            ['MAX', 'paid_on'],
            ['MAX', 'payment_method'],
            ['INTEGER', 'amount_cents'],
        ])
        ->and(($this->codes)(($this->pay)($account, 1, ['paid_on' => 20261224, 'payment_method' => 1])->assertUnprocessable()))->toEqualCanonicalizing([
            ['STRING', 'paid_on'],
            ['STRING', 'payment_method'],
        ]);

    /* The installment is looked up before the body is checked. */
    $this->postJson("/api/v1/treatment-plans/{$account['plan_id']}/installments/".Uuid::generate($this->clock)->value.'/payments', [])
        ->assertNotFound()->assertJsonPath('code', 'INSTALLMENT_NOT_FOUND');

    ($this->pay)($account, 1, ['amount_cents' => '-5'])->assertUnprocessable()->assertJsonPath('violations.0.code', 'PAYMENT_AMOUNT_INVALID');
    expect(($this->outbox)('receivables.installment_paid.v1'))->toBe([]);
});

test('RN-FIN-011: by credit card the payment date suggested is the due date, never in the future nor before the approval; otherwise today', function (): void {
    $card = ($this->approved)(['payment_method' => 'credit_card']);
    $pix = ($this->approved)();

    expect(array_column($card['installments'], 'suggested_paid_on'))->toBe(['2026-12-24', '2026-12-24', '2026-12-24'])
        ->and(array_column($pix['installments'], 'suggested_paid_on'))->toBe(['2026-12-24', '2026-12-24', '2026-12-24']);

    $this->clock->setTo('2027-02-01 09:00:00');
    $card = $this->getJson("/api/v1/treatment-plans/{$card['plan_id']}/installments")->json('data');
    $pix = $this->getJson("/api/v1/treatment-plans/{$pix['plan_id']}/installments")->json('data');

    expect(array_column($card['installments'], 'suggested_paid_on'))->toBe(['2026-12-24', '2027-01-24', '2027-02-01'])
        ->and(array_column($pix['installments'], 'suggested_paid_on'))->toBe(['2027-02-01', '2027-02-01', '2027-02-01']);

    $early = ($this->approved)(['payment_method' => 'credit_card', 'installments' => [
        ['amount_cents' => 30000, 'due_date' => '2027-01-10', 'payment_method' => 'credit_card'],
    ]]);
    expect($early['installments'][0]['suggested_paid_on'])->toBe('2027-02-01')
        ->and($early['approved_on'])->toBe('2027-02-01');
});

test('RN-FIN-014: a reversal needs a reason, keeps the payment marked and puts its value back in the balance; a second one is refused', function (): void {
    $account = ($this->approved)();
    $paid = ($this->pay)($account, 1, ['amount_cents' => 10000])->json('data');
    $payment = $paid['installments'][0]['payments'][0]['id'];

    expect(($this->codes)(($this->reverse)($account, $payment, [])->assertUnprocessable()))->toBe([['REVERSAL_REASON_REQUIRED', 'reason']])
        ->and(($this->codes)(($this->reverse)($account, $payment, ['reason' => "  \n "])->assertUnprocessable()))->toBe([['REVERSAL_REASON_REQUIRED', 'reason']])
        ->and(($this->codes)(($this->reverse)($account, $payment, ['reason' => str_repeat('a', 501)])->assertUnprocessable()))->toBe([['TEXT_TOO_LONG', 'reason']])
        ->and(($this->codes)(($this->reverse)($account, $payment, ['reason' => str_repeat('a', 5001)])->assertUnprocessable()))->toBe([['MAX', 'reason']])
        ->and(($this->codes)(($this->reverse)($account, $payment, ['reason' => ['a']])->assertUnprocessable()))->toBe([['STRING', 'reason']]);

    $this->clock->advance('PT1H');
    $data = ($this->reverse)($account, $payment, ['reason' => "  Valor   digitado\r\nerrado.  "])->assertOk()->json('data');
    expect($data['installments'][0])->toMatchArray(['paid_cents' => 0, 'balance_cents' => 10000, 'status' => 'open'])
        ->and($data['installments'][0]['payments'])->toHaveCount(1)
        ->and($data['installments'][0]['payments'][0])->toMatchArray([
            'id' => $payment,
            'amount_cents' => 10000,
            'reversed' => true,
            'reversal' => ['by' => $this->maria->value, 'by_name' => 'Maria Teles', 'at' => '2026-12-24T10:00:00-03:00', 'reason' => "Valor digitado\nerrado."],
        ])
        ->and($data)->toMatchArray(['paid_cents' => 0, 'open_cents' => 30000]);

    ($this->reverse)($account, $payment)->assertStatus(409)->assertJsonPath('code', 'PAYMENT_ALREADY_REVERSED');
    ($this->reverse)($account, Uuid::generate($this->clock)->value)->assertNotFound()->assertJsonPath('code', 'PAYMENT_NOT_FOUND');

    expect(($this->outbox)('receivables.installment_payment_reversed.v1'))->toEqual([[
        'payment_id' => $payment,
        'installment_id' => $account['installments'][0]['id'],
        'installment_number' => 1,
        'plan_id' => $account['plan_id'],
        'patient_id' => $this->mariana->value,
        'amount_cents' => 10000,
        'balance_cents' => 10000,
        'plan_open_cents' => 30000,
        'reversed_by' => $this->maria->value,
    ]]);
    $audit = ($this->audits)('receivables.payment_reversed')->sole();
    expect($audit->subject_id)->toBe($payment)
        ->and(json_decode($audit->metadata, true))->toEqual([
            'plan_id' => $account['plan_id'],
            'installment_id' => $account['installments'][0]['id'],
            'installment_number' => 1,
            'amount_cents' => 10000,
            'reason' => "Valor digitado\nerrado.",
        ]);

    /* To fix the value, reverse and record again (RN-FIN-014). */
    $again = ($this->pay)($account, 1, ['amount_cents' => 10000])->assertCreated()->json('data');
    expect($again['installments'][0])->toMatchArray(['paid_cents' => 10000, 'status' => 'paid'])
        ->and($again['installments'][0]['payments'])->toHaveCount(2);
});

test('RN-FIN-014: a reversed down payment leaves the first installment open again', function (): void {
    $account = ($this->approved)(['down_payment' => true]);
    $payment = $account['installments'][0]['payments'][0]['id'];

    $data = ($this->reverse)($account, $payment)->assertOk()->json('data');

    expect($data['installments'][0])->toMatchArray(['status' => 'open', 'balance_cents' => 10000])
        ->and($data['open_cents'])->toBe(30000);
});

test('RN-FIN-012: the invoice mark changes at any time, paid installment included, and goes into the audit when it changes', function (): void {
    $account = ($this->approved)(['down_payment' => true]);

    expect(($this->invoice)($account, 1, ['invoice_issued' => true])->assertOk()->json('data.installments.0.invoice_issued'))->toBeTrue();
    expect(($this->invoice)($account, 1, ['invoice_issued' => true])->assertOk()->json('data.installments.0.invoice_issued'))->toBeTrue();
    expect(($this->invoice)($account, 2, ['invoice_issued' => true])->assertOk()->json('data.installments.1.invoice_issued'))->toBeTrue();
    expect(($this->invoice)($account, 1, ['invoice_issued' => false])->assertOk()->json('data.installments.0.invoice_issued'))->toBeFalse();
    ($this->invoice)($account, 1, [])->assertUnprocessable();

    $audits = ($this->audits)('receivables.invoice_marked');
    expect($audits)->toHaveCount(3)
        ->and($audits[0]->subject_id)->toBe($account['installments'][0]['id'])
        ->and(json_decode($audits[0]->metadata, true))->toEqual(['plan_id' => $account['plan_id'], 'installment_number' => 1, 'invoice_issued' => true])
        ->and(json_decode($audits[2]->metadata, true))->toEqual(['plan_id' => $account['plan_id'], 'installment_number' => 1, 'invoice_issued' => false]);

    $this->putJson("/api/v1/treatment-plans/{$account['plan_id']}/installments/".Uuid::generate($this->clock)->value.'/invoice', ['invoice_issued' => true])
        ->assertNotFound()->assertJsonPath('code', 'INSTALLMENT_NOT_FOUND');
});

test('RN-FIN-007: the due date and the expected method of an installment not paid change, with the version and into the audit; the value does not', function (): void {
    $account = ($this->approved)(['down_payment' => true]);

    $data = ($this->reschedule)($account, 2, ['due_date' => '2027-02-10', 'payment_method' => 'boleto'])->assertOk()->json('data');
    expect($data['installments'][1])->toMatchArray(['amount_cents' => 10000, 'due_date' => '2027-02-10', 'payment_method' => 'boleto'])
        ->and($data['version'])->toBe(2);

    ($this->reschedule)($account, 3, ['due_date' => '2027-03-10'])->assertStatus(409)->assertJsonPath('code', 'VERSION_CONFLICT');

    $method = ($this->reschedule)($data, 3, ['payment_method' => 'cash'])->assertOk()->json('data');
    expect($method['installments'][2])->toMatchArray(['due_date' => '2027-02-24', 'payment_method' => 'cash']);
    $date = ($this->reschedule)($method, 3, ['due_date' => '2026-12-01'])->assertOk()->json('data');
    expect($date['installments'][2])->toMatchArray(['due_date' => '2026-12-01', 'payment_method' => 'cash', 'overdue' => true]);

    ($this->reschedule)($date, 1, ['due_date' => '2027-01-05'])->assertStatus(409)->assertJsonPath('code', 'INSTALLMENT_ALREADY_PAID');

    $partial = ($this->pay)($date, 2, ['amount_cents' => 4000])->json('data');
    ($this->reschedule)($partial, 2, ['due_date' => '2027-02-15'])->assertOk()->assertJsonPath('data.installments.1.due_date', '2027-02-15');

    expect(($this->codes)(($this->reschedule)($partial, 3, ['due_date' => '2027-02-31', 'payment_method' => 'bitcoin'])->assertUnprocessable()))->toBe([
        ['DATE_INVALID', 'due_date'],
        ['PAYMENT_METHOD_INVALID', 'payment_method'],
    ]);
    $this->patchJson("/api/v1/treatment-plans/{$account['plan_id']}/installments/{$account['installments'][1]['id']}", ['due_date' => '2027-02-10'])
        ->assertUnprocessable()->assertJsonPath('violations.0.field', 'version');
    expect(($this->codes)(($this->reschedule)($partial, 3, ['version' => 0])->assertUnprocessable()))->toBe([['MIN', 'version']])
        ->and(($this->codes)(($this->reschedule)($partial, 3, ['version' => 'dois'])->assertUnprocessable()))->toBe([['INTEGER', 'version']])
        ->and(($this->codes)(($this->reschedule)($partial, 3, ['due_date' => 20270210, 'payment_method' => 3])->assertUnprocessable()))->toEqualCanonicalizing([['STRING', 'due_date'], ['STRING', 'payment_method']])
        ->and(($this->codes)(($this->reschedule)($partial, 3, ['due_date' => str_repeat('2', 31), 'payment_method' => str_repeat('p', 31)])->assertUnprocessable()))->toEqualCanonicalizing([['MAX', 'due_date'], ['MAX', 'payment_method']]);

    $audit = ($this->audits)('receivables.installment_rescheduled')->first();
    expect($audit->subject_id)->toBe($account['installments'][1]['id'])
        ->and(json_decode($audit->metadata, true))->toEqual([
            'plan_id' => $account['plan_id'],
            'installment_number' => 2,
            'due_date_from' => '2027-01-24',
            'due_date_to' => '2027-02-10',
            'payment_method_from' => 'pix',
            'payment_method_to' => 'boleto',
        ]);
});

test('RN-FIN-009: without payments.manage nothing is recorded, reversed, marked or rescheduled, but the installments are seen', function (): void {
    $account = ($this->approved)(['down_payment' => true]);
    $payment = $account['installments'][0]['payments'][0]['id'];
    expect($account['may_manage_payments'])->toBeTrue();

    ($this->permissions)($this->joana, ['payments.manage']);
    ($this->as)($this->joana);

    ($this->pay)($account, 2)->assertForbidden();
    ($this->reverse)($account, $payment)->assertForbidden();
    ($this->invoice)($account, 2, ['invoice_issued' => true])->assertForbidden();
    ($this->reschedule)($account, 2, ['due_date' => '2027-02-10'])->assertForbidden();

    $seen = $this->getJson("/api/v1/treatment-plans/{$account['plan_id']}/installments")->assertOk()->json('data');
    expect($seen['may_manage_payments'])->toBeFalse()
        ->and($seen['version'])->toBe(1)
        ->and(($this->outbox)('receivables.installment_paid.v1'))->toHaveCount(1);
});

test('RN-FIN-009: a removed patient\'s plan takes no payment and an unknown installment answers 404', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Paciente Removida');
    $account = ($this->approved)([], null, $removed);
    RemovedDebtor::remove($this->clinic, $removed, $this->maria);

    ($this->pay)($account, 1)->assertNotFound()->assertJsonPath('code', 'PLAN_INSTALLMENTS_NOT_FOUND');

    $other = ($this->approved)();
    $this->postJson("/api/v1/treatment-plans/{$other['plan_id']}/installments/{$account['installments'][0]['id']}/payments", ['paid_on' => '2026-12-24', 'payment_method' => 'pix', 'amount_cents' => 100])
        ->assertNotFound()->assertJsonPath('code', 'INSTALLMENT_NOT_FOUND');
});

test('RN-FIN-022: a patient with an installment overdue is defaulting, even partially paid, until it is settled (RN-FIN-020, RN-FIN-021)', function (): void {
    $account = ($this->approved)();
    $settled = ($this->approved)(['installments_count' => 1, 'down_payment' => true], 12000);
    $other = AppointmentInput::patient($this->clinic, 'Juliana Prado');
    ($this->approved)([], null, $other);
    $summary = fn (): array => $this->getJson("/api/v1/patients/{$this->mariana->value}/receivables")->assertOk()->json('data');

    expect($summary())->toEqual([
        'patient_id' => $this->mariana->value,
        'open_cents' => 30000,
        'overdue_cents' => 0,
        'overdue_installments' => 0,
        'defaulting' => false,
        'plans' => [
            ['plan_id' => $account['plan_id'], 'number' => '2026-001', 'approved_on' => '2026-12-24', 'total_cents' => 30000, 'paid_cents' => 0, 'open_cents' => 30000, 'overdue_cents' => 0, 'settled' => false, 'cancelled' => false],
            ['plan_id' => $settled['plan_id'], 'number' => '2026-002', 'approved_on' => '2026-12-24', 'total_cents' => 12000, 'paid_cents' => 12000, 'open_cents' => 0, 'overdue_cents' => 0, 'settled' => true, 'cancelled' => false],
        ],
    ]);

    $this->clock->setTo('2026-12-25 08:00:00');
    ($this->pay)($account, 1, ['amount_cents' => 4000]);
    expect($summary())->toMatchArray(['open_cents' => 26000, 'overdue_cents' => 6000, 'overdue_installments' => 1, 'defaulting' => true])
        ->and($summary()['plans'][0])->toMatchArray(['paid_cents' => 4000, 'overdue_cents' => 6000, 'settled' => false]);
    expect($this->getJson("/api/v1/treatment-plans/{$account['plan_id']}/installments")->json('data'))->toMatchArray(['overdue_cents' => 6000]);

    $this->clock->setTo('2027-02-25 08:00:00');
    expect($summary())->toMatchArray(['overdue_cents' => 26000, 'overdue_installments' => 3]);

    $paid = ($this->pay)($account, 1, ['amount_cents' => 6000])->json('data');
    ($this->pay)($paid, 2, ['amount_cents' => 10000]);
    ($this->pay)($paid, 3, ['amount_cents' => 10000]);
    expect($summary())->toMatchArray(['open_cents' => 0, 'overdue_cents' => 0, 'overdue_installments' => 0, 'defaulting' => false])
        ->and($summary()['plans'][0]['settled'])->toBeTrue();
});

test('RN-FIN-022: without plans.view or for a removed patient there is no summary', function (): void {
    $removed = AppointmentInput::patient($this->clinic, 'Paciente Removida');
    $this->deleteJson("/api/v1/patients/{$removed->value}")->assertNoContent();
    $this->getJson("/api/v1/patients/{$removed->value}/receivables")->assertNotFound()->assertJsonPath('code', 'PATIENT_NOT_FOUND');

    $fresh = AppointmentInput::patient($this->clinic, 'Juliana Prado');
    expect($this->getJson("/api/v1/patients/{$fresh->value}/receivables")->assertOk()->json('data'))
        ->toMatchArray(['open_cents' => 0, 'defaulting' => false, 'plans' => []]);

    ($this->permissions)($this->joana, ['plans.view']);
    ($this->as)($this->joana);
    $this->getJson("/api/v1/patients/{$this->mariana->value}/receivables")->assertForbidden();
});
