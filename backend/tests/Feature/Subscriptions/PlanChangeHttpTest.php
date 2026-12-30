<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ChangePlan\ConfirmPlanChange;
use OdontoApp\Subscriptions\Application\ChangePlan\ListPlanChanges;
use OdontoApp\Subscriptions\Application\ChangePlan\RejectPlanChange;
use OdontoApp\Subscriptions\Application\ChangePlan\RequestPlanChange;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\ExceededLimit;
use OdontoApp\Subscriptions\Contracts\Accounts\InvoiceRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChangeRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanChanges;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequestRepository;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresPlanChanges;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresPlanChangeRequestRepository;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\PlanChangesController;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\RequestPlanChangeController;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The change of plans, from the request of the titular to the decision of the
 * backoffice, each on its own role (RN-ASS-070, RN-ASS-071, RN-ASS-011).
 */

mutates(
    RequestPlanChange::class, ListPlanChanges::class, ConfirmPlanChange::class, RejectPlanChange::class,
    PostgresPlanChangeRequestRepository::class, PostgresPlanChanges::class, PlanChangesController::class, RequestPlanChangeController::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-03-01 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->essential = PlanInput::hire($this->clinic);
    $this->clinicPlan = PlanInput::create(['name' => 'Clínica', 'priceCents' => 39990, 'maxProfessionals' => 6, 'maxUsers' => null, 'maxExamStorageGb' => 100]);
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->ask = fn (mixed $plan): TestResponse => ($this->as)($this->maria)->postJson('/api/v1/subscription/plan-changes', ['plan_id' => $plan instanceof Uuid ? $plan->value : $plan]);
    $this->asked = fn (Uuid $plan): Uuid => new Uuid(($this->ask)($plan)->assertCreated()->json('data.request_id'));
    $this->history = fn (): array => ($this->as)($this->maria)->getJson('/api/v1/subscription/plan-changes')->assertOk()->json('data');
    $this->bo = static fn (callable $work): mixed => AsOperator::run(static fn (): mixed => OnBackofficeRole::run(static fn (): mixed => $work(app(PlanChanges::class))));
    $this->hired = fn (): array => (static fn ($s): array => [$s->planName, $s->planVersion, $s->maxProfessionals, $s->nextCycleOn->format('Y-m-d')])(
        ($this->bo)(fn () => app(AccountSubscriptions::class)->of([$this->clinic]))[$this->clinic->value],
    );
    $this->audit = fn (string $action): array => InTenant::run($this->clinic, static fn (): array => DB::table('shared.audit_log')->where('action', $action)->orderBy('occurred_at')->get()
        ->map(static fn (object $row): array => [$row->actor_id, json_decode($row->metadata, true)])->all());
});

test('RN-ASS-070: the titular asks for a plan and nothing changes until the decision', function (): void {
    $request = ($this->asked)($this->clinicPlan);

    expect(($this->history)())->toBe([[
        'request_id' => $request->value,
        'plan_id' => $this->clinicPlan->value,
        'plan_name' => 'Clínica',
        'price_cents' => 39990,
        'billing_period' => 'monthly',
        'status' => 'open',
        'requested_at' => '2027-03-01T12:00:00+00:00',
        'decided_at' => null,
    ]])
        ->and(($this->hired)())->toBe(['Essencial', 1, 2, '2027-05-01'])
        ->and(($this->audit)('subscriptions.plan_change_requested'))->toEqual([[$this->maria->value, ['plan_id' => $this->clinicPlan->value, 'plan_version' => 1, 'replaces' => null]]]);
});

test('RN-ASS-070: a new request replaces the open one', function (): void {
    $other = PlanInput::create(['name' => 'Rede', 'priceCents' => 79990]);
    $first = ($this->asked)($this->clinicPlan);
    $this->clock->advance('PT1M');
    $second = ($this->asked)($other);

    expect(array_map(static fn (array $r): array => [$r['request_id'], $r['status'], $r['decided_at']], ($this->history)()))->toBe([
        [$second->value, 'open', null],
        [$first->value, 'replaced', '2027-03-01T12:01:00+00:00'],
    ])
        ->and(($this->audit)('subscriptions.plan_change_requested')[1][1]['replaces'])->toBe($first->value)
        ->and(Violated::error(fn () => ($this->bo)(fn (PlanChanges $c) => $c->confirm($this->clinic, $first)))->errorCode)->toBe('PLAN_CHANGE_NOT_OPEN');
});

test('RN-ASS-070: only a plan of the site can be asked for', function (): void {
    $hidden = PlanInput::create(['name' => 'Negociado', 'visibleOnSite' => false]);
    $off = PlanInput::create(['name' => 'Antigo']);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($off, false));
    $code = fn (mixed $plan): array => ($this->ask)($plan)->assertUnprocessable()->json('violations.0');

    expect($code($hidden))->toMatchArray(['code' => 'SUBSCRIPTION_PLAN_UNAVAILABLE', 'field' => 'plan_id'])
        ->and($code($off)['code'])->toBe('SUBSCRIPTION_PLAN_UNAVAILABLE')
        ->and($code('clinica')['code'])->toBe('SUBSCRIPTION_PLAN_UNAVAILABLE')
        ->and($code(' '))->toMatchArray(['code' => 'SUBSCRIPTION_PLAN_REQUIRED', 'field' => 'plan_id'])
        ->and($code(['x'])['code'])->toBe('SUBSCRIPTION_PLAN_REQUIRED')
        ->and($code($this->essential)['code'])->toBe('PLAN_CHANGE_SAME_PLAN')
        ->and(($this->history)())->toBe([]);
});

test('RN-ASS-070: only the titular asks and sees the requests', function (): void {
    $rui = IdentityInput::professionalOf($this->clinic, $this->maria);

    ($this->as)($rui)->postJson('/api/v1/subscription/plan-changes', ['plan_id' => $this->clinicPlan->value])->assertForbidden()->assertJsonPath('code', 'SUBSCRIPTION_TITULAR_ONLY');
    ($this->as)($rui)->getJson('/api/v1/subscription/plan-changes')->assertForbidden()->assertJsonPath('code', 'SUBSCRIPTION_TITULAR_ONLY');
    expect(($this->history)())->toBe([]);
});

test('RN-ASS-070: an account without a plan has nothing to change', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra@sorriso.example');

    ($this->as)($other['user'])->postJson('/api/v1/subscription/plan-changes', ['plan_id' => $this->clinicPlan->value])->assertNotFound()->assertJsonPath('code', 'SUBSCRIPTION_NOT_FOUND');
});

test('RN-ASS-071: confirmed, the limits change now and the next invoice has the new price, on the same day', function (): void {
    $request = ($this->asked)($this->clinicPlan);
    $this->clock->advance('P2D');
    ($this->bo)(fn (PlanChanges $c) => $c->confirm($this->clinic, $request));

    expect(($this->hired)())->toBe(['Clínica', 1, 6, '2027-05-01'])
        ->and(($this->as)($this->maria)->getJson('/api/v1/subscription/usage')->json('data.professionals.limit'))->toBe(6)
        ->and([($this->history)()[0]['status'], ($this->history)()[0]['decided_at']])->toBe(['confirmed', '2027-03-03T12:00:00+00:00'])
        ->and(($this->audit)('subscriptions.plan_changed'))->toEqual([[AsOperator::ID, [
            'from_plan_id' => $this->essential->value, 'from_version' => 1, 'to_plan_id' => $this->clinicPlan->value, 'to_version' => 1, 'request_id' => $request->value,
        ]]]);

    $this->clock->setTo('2027-05-01 12:00:00');
    InvoiceInput::issueDue();
    expect(array_map(static fn (InvoiceRecord $i): array => [$i->planName, $i->priceCents, $i->periodStartsOn->format('Y-m-d')], InvoiceInput::of($this->clinic)))->toBe([['Clínica', 39990, '2027-05-01']]);
});

test('RN-ASS-071: on a yearly plan the new price waits for the renewal', function (): void {
    $yearly = PlanInput::create(['name' => 'Anual', 'priceCents' => 199900, 'billingPeriod' => 'yearly']);
    $first = ($this->asked)($yearly);
    ($this->bo)(fn (PlanChanges $c) => $c->confirm($this->clinic, $first));
    $this->clock->setTo('2027-05-01 12:00:00');
    InvoiceInput::issueDue();
    $second = ($this->asked)($this->clinicPlan);
    ($this->bo)(fn (PlanChanges $c) => $c->confirm($this->clinic, $second));

    $this->clock->setTo('2028-04-30 12:00:00');
    InvoiceInput::issueDue();
    expect(InvoiceInput::of($this->clinic))->toHaveCount(1);

    // The first invoice was never paid: only the date of the renewal matters here.
    expect(($this->hired)())->toBe(['Clínica', 1, 6, '2028-05-01']);
});

test('RN-ASS-005: the account hires the version the titular saw, also after the plan changed', function (): void {
    $request = ($this->asked)($this->clinicPlan);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($this->clinicPlan, PlanInput::data(['name' => 'Clínica', 'priceCents' => 49990, 'maxProfessionals' => 8]), 1));
    ($this->bo)(fn (PlanChanges $c) => $c->confirm($this->clinic, $request));

    expect(($this->hired)())->toBe(['Clínica', 1, 6, '2027-05-01']);
});

test('RN-ASS-070: refused, the plan stays, and the titular never receives the reason', function (): void {
    $request = ($this->asked)($this->clinicPlan);
    ($this->bo)(fn (PlanChanges $c) => $c->reject($this->clinic, $request, '  Preço em revisão '));
    $found = ($this->bo)(fn (PlanChanges $c) => $c->find($request));

    expect(($this->hired)()[0])->toBe('Essencial')
        ->and(($this->history)()[0]['status'])->toBe('rejected')
        ->and(json_encode(($this->history)(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))->not->toContain('revisão')
        ->and([$found->status, $found->rejectionReason])->toBe(['rejected', 'Preço em revisão'])
        ->and(($this->audit)('subscriptions.plan_change_rejected'))->toEqual([[AsOperator::ID, ['plan_id' => $this->clinicPlan->value, 'reason' => 'Preço em revisão']]])
        ->and(fn () => InTenant::run($this->clinic, fn () => DB::table(PostgresPlanChangeRequestRepository::TABLE)->value('rejection_reason')))->toThrow(QueryException::class, 'permission denied');
});

test('RN-ASS-070: a decision needs an open request of the account, an active plan and a reason to refuse', function (): void {
    $request = ($this->asked)($this->clinicPlan);
    $missing = new Uuid('01936a00-0000-7000-8000-0000000000ff');
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra@sorriso.example')['clinic'];
    $code = fn (callable $work): string => Violated::error(fn () => ($this->bo)($work))->errorCode;

    expect($code(fn (PlanChanges $c) => $c->reject($this->clinic, $request, ' ')))->toBe('REASON_REQUIRED')
        ->and($code(fn (PlanChanges $c) => $c->confirm($missing, $request)))->toBe('CLINIC_NOT_FOUND')
        ->and($code(fn (PlanChanges $c) => $c->reject($missing, $request, 'x')))->toBe('CLINIC_NOT_FOUND')
        ->and($code(fn (PlanChanges $c) => $c->confirm($this->clinic, $missing)))->toBe('PLAN_CHANGE_NOT_FOUND')
        ->and($code(fn (PlanChanges $c) => $c->confirm($other, $request)))->toBe('PLAN_CHANGE_NOT_FOUND');

    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($this->clinicPlan, false));
    expect($code(fn (PlanChanges $c) => $c->confirm($this->clinic, $request)))->toBe('SUBSCRIPTION_PLAN_UNAVAILABLE')
        ->and(($this->bo)(fn (PlanChanges $c) => $c->find($request))->planActive)->toBeFalse()
        ->and(($this->history)()[0]['status'])->toBe('open');
});

test('RN-ASS-011: the backoffice is warned of each limit below the use, and may confirm all the same', function (): void {
    IdentityInput::professionalOf($this->clinic, $this->maria);
    $small = PlanInput::create(['name' => 'Consultório', 'priceCents' => 9990, 'maxProfessionals' => 1, 'maxUsers' => 1, 'maxExamStorageGb' => 1]);
    $use = fn (int $bytes) => InTenant::run($this->clinic, fn () => DB::table('clinical.exam_storage_usage')->updateOrInsert(['clinic_id' => $this->clinic->value], ['used_bytes' => $bytes]));
    $exceeded = fn (Uuid $request): array => array_map(static fn (ExceededLimit $l): array => [$l->limit, $l->used, $l->max], ($this->bo)(fn (PlanChanges $c) => $c->exceededLimits($c->find($request))));

    $use(1024 ** 3);
    expect($exceeded(($this->asked)($small)))->toBe([['professionals', 2, 1], ['users', 2, 1]]);

    $use(1024 ** 3 + 1);
    $request = ($this->asked)($small);
    expect($exceeded($request))->toBe([['professionals', 2, 1], ['users', 2, 1], ['exam_storage', 1024 ** 3 + 1, 1024 ** 3]])
        ->and($exceeded(($this->asked)($this->clinicPlan)))->toBe([]);

    $again = ($this->asked)($small);
    ($this->bo)(fn (PlanChanges $c) => $c->confirm($this->clinic, $again));
    expect(($this->hired)()[0])->toBe('Consultório');
});

test('RN-BKO-019: the backoffice reads the requests of every account: the open ones from the oldest', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra@sorriso.example');
    PlanInput::hire($other['clinic'], ['name' => 'Básico']);
    $first = ($this->asked)($this->clinicPlan);
    $this->clock->advance('PT1M');
    ($this->as)($other['user'])->postJson('/api/v1/subscription/plan-changes', ['plan_id' => $this->clinicPlan->value])->assertCreated();
    $ids = fn (?string $status, int $page = 1, int $perPage = 10): array => (static fn ($p): array => [array_map(static fn (PlanChangeRecord $r): string => $r->clinicId->value, $p->requests), $p->total])(
        ($this->bo)(fn (PlanChanges $c) => $c->search($status, $page, $perPage)),
    );
    $record = ($this->bo)(fn (PlanChanges $c) => $c->find($first));

    expect($ids('open'))->toBe([[$this->clinic->value, $other['clinic']->value], 2])
        ->and($ids(null))->toBe([[$other['clinic']->value, $this->clinic->value], 2])
        ->and($ids('open', 2, 1))->toBe([[$other['clinic']->value], 2])
        ->and($ids('confirmed'))->toBe([[], 0])
        ->and([$record->from->planName, $record->from->planVersion, $record->from->priceCents, $record->from->maxUsers])->toBe(['Essencial', 1, 19990, 5])
        ->and([$record->to->planName, $record->to->priceCents, $record->to->maxProfessionals, $record->to->maxUsers, $record->to->maxExamStorageGb])->toBe(['Clínica', 39990, 6, null, 100])
        ->and([$record->planActive, $record->decidedAt, $record->rejectionReason])->toBe([true, null, null])
        ->and(($this->bo)(fn (PlanChanges $c) => $c->find(new Uuid('01936a00-0000-7000-8000-0000000000ff'))))->toBeNull();
});

test('RN-IAM-001: a clinic never sees the request of another, and the database keeps one open for each', function (): void {
    $other = IdentityInput::account(ClinicInput::OTHER_CNPJ, 'outra@sorriso.example');
    ($this->asked)($this->clinicPlan);

    expect(($this->as)($other['user'])->getJson('/api/v1/subscription/plan-changes')->json('data'))->toBe([]);

    // The open request is not seen by the use case, as when two arrive together.
    $real = app(PostgresPlanChangeRequestRepository::class);
    $blind = Mockery::mock(PlanChangeRequestRepository::class);
    $blind->shouldReceive('openForUpdate')->andReturnNull();
    $blind->shouldReceive('save')->andReturnUsing($real->save(...));
    $this->app->instance(PlanChangeRequestRepository::class, $blind);
    $ask = fn () => InTenant::run($this->clinic, fn () => app(RequestPlanChange::class)->handle(new Actor($this->maria, $this->clinic, true, true), $this->clinicPlan->value));
    expect(Violated::error($ask)->errorCode)->toBe('VERSION_CONFLICT');
});

test('RN-ASS-070: a request read before a decision is not saved over it', function (): void {
    ($this->asked)($this->clinicPlan);

    $error = InTenant::run($this->clinic, function () {
        $requests = app(PlanChangeRequestRepository::class);
        [$first, $stale] = [$requests->openForUpdate(), $requests->openForUpdate()];
        $first->replace($this->clock->now());
        $requests->save($first);
        $stale->replace($this->clock->now());

        return Violated::error(fn () => $requests->save($stale));
    });
    expect($error->errorCode)->toBe('VERSION_CONFLICT');
});

test('T-099: without an operator nobody decides a request', function (): void {
    $request = ($this->asked)($this->clinicPlan);

    foreach ([fn () => app(PlanChanges::class)->confirm($this->clinic, $request), fn () => app(PlanChanges::class)->reject($this->clinic, $request, 'x')] as $call) {
        expect(Violated::error(fn () => OnBackofficeRole::run($call))->errorCode)->toBe('OPERATOR_REQUIRED');
    }
});
