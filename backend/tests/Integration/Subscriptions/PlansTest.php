<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ChangePlanAvailability\ChangePlanAvailability;
use OdontoApp\Subscriptions\Application\CreatePlan\CreatePlan;
use OdontoApp\Subscriptions\Application\EditPlan\EditPlan;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\PlanVersionRecord;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Contracts\SitePlan;
use OdontoApp\Subscriptions\Contracts\SitePlans;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresSubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionPlanRepository;
use OdontoApp\Subscriptions\Infrastructure\PostgresSitePlans;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\PlanInput;

/*
 * The plans of the platform on the odonto_backoffice role, and what the site
 * may read as odonto_app (RN-ASS-001 to RN-ASS-006, ADR-0013 §8).
 */

mutates(
    CreatePlan::class,
    EditPlan::class,
    ChangePlanAvailability::class,
    PostgresSubscriptionPlans::class,
    PostgresSubscriptionPlanRepository::class,
    PostgresSitePlans::class,
);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-30 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
});

test('RN-ASS-002: a plan survives the round trip to the database', function (): void {
    $limited = PlanInput::find(PlanInput::create());
    $open = PlanInput::find(PlanInput::create(['name' => 'Cortesia', 'priceCents' => 0, 'billingPeriod' => 'yearly', 'maxProfessionals' => null, 'maxUsers' => null, 'maxExamStorageGb' => null, 'visibleOnSite' => false]));

    expect($limited->plan)->toEqual(PlanInput::data())
        ->and([$limited->active, $limited->currentVersion, $limited->accounts, $limited->version])->toBe([true, 1, 0, 1])
        ->and([$open->plan->priceCents, $open->plan->billingPeriod, $open->plan->maxProfessionals, $open->plan->maxUsers, $open->plan->maxExamStorageGb, $open->plan->visibleOnSite])
        ->toBe([0, 'yearly', null, null, null, false]);
});

test('RN-ASS-005: a change of price keeps the earlier version; a change of name does not make one', function (): void {
    $id = PlanInput::create();
    $this->clock->advance('P1D');

    $second = PlanInput::manage(fn (SubscriptionPlans $plans): int => $plans->update($id, PlanInput::data(['priceCents' => 24990, 'maxUsers' => 8]), 1));
    $third = PlanInput::manage(fn (SubscriptionPlans $plans): int => $plans->update($id, PlanInput::data(['priceCents' => 24990, 'maxUsers' => 8, 'name' => 'Essencial 2027']), 2));
    $versions = PlanInput::manage(fn (SubscriptionPlans $plans): array => $plans->versions($id));

    expect([$second, $third])->toBe([2, 2])
        ->and(PlanInput::find($id)->plan->name)->toBe('Essencial 2027')
        ->and(PlanInput::find($id)->version)->toBe(3)
        ->and(array_map(static fn (PlanVersionRecord $v): array => [$v->number, $v->priceCents, $v->billingPeriod, $v->maxProfessionals, $v->maxUsers, $v->maxExamStorageGb, $v->createdAt->format('Y-m-d'), $v->accounts], $versions))->toBe([
            [2, 24990, 'monthly', 2, 8, 20, '2026-12-31', 0],
            [1, 19990, 'monthly', 2, 5, 20, '2026-12-30', 0],
        ]);
});

test('RN-ASS-005: an edit over an older copy of the plan is refused', function (): void {
    $id = PlanInput::create();
    PlanInput::manage(fn (SubscriptionPlans $plans): int => $plans->update($id, PlanInput::data(['name' => 'Outro']), 1));

    expect(Violated::error(fn () => PlanInput::manage(fn (SubscriptionPlans $plans): int => $plans->update($id, PlanInput::data(['priceCents' => 1]), 1))))
        ->errorCode->toBe('VERSION_CONFLICT')
        ->and(PlanInput::find($id)->currentVersion)->toBe(1);
});

test('RN-ASS-005: two changes at the same time: the second is refused by the database', function (): void {
    $id = PlanInput::create();

    OnBackofficeRole::run(function () use ($id): void {
        $repository = app(PostgresSubscriptionPlanRepository::class);
        $first = $repository->get($id);
        $second = $repository->get($id);
        $first->edit(PlanInput::definition(['priceCents' => 100]), $this->clock->now());
        $repository->save($first);
        $second->edit(PlanInput::definition(['priceCents' => 200]), $this->clock->now());

        expect(Violated::error(fn () => $repository->save($second))->errorCode)->toBe('VERSION_CONFLICT')
            ->and($repository->get($id)->current()->terms->price->cents)->toBe(100);
    });
});

test('RN-ASS-001: the list shows the active plans first, then by name', function (): void {
    PlanInput::create(['name' => 'Rede']);
    $off = PlanInput::create(['name' => 'Antigo']);
    PlanInput::create(['name' => 'Clínica']);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($off, false));

    expect(array_map(static fn (PlanRecord $r): array => [$r->plan->name, $r->active], PlanInput::manage(fn (SubscriptionPlans $plans): array => $plans->all())))
        ->toBe([['Clínica', true], ['Rede', true], ['Antigo', false]]);
});

test('RN-ASS-001: an unknown plan is not found', function (): void {
    $unknown = new Uuid('01936c00-0000-7000-8000-0000000000ff');

    expect(PlanInput::manage(fn (SubscriptionPlans $plans): ?PlanRecord => $plans->find($unknown)))->toBeNull()
        ->and(Violated::error(fn () => PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($unknown, false))))
        ->errorCode->toBe('SUBSCRIPTION_PLAN_NOT_FOUND')
        ->kind->toBe(ErrorKind::NotFound);
});

test('RN-BKO-016: creating or changing a plan needs a recent second factor', function (string $action): void {
    $id = PlanInput::create();
    $calls = [
        'create' => fn (SubscriptionPlans $plans) => $plans->create(PlanInput::data()),
        'update' => fn (SubscriptionPlans $plans) => $plans->update($id, PlanInput::data(['priceCents' => 1]), 1),
        'deactivate' => fn (SubscriptionPlans $plans) => $plans->changeAvailability($id, false),
    ];

    $error = Violated::error(fn () => AsOperator::run(fn () => OnBackofficeRole::run(fn () => $calls[$action](app(SubscriptionPlans::class))), recentSecondFactor: false));

    expect($error->errorCode)->toBe('STEP_UP_REQUIRED')
        ->and(PlanInput::find($id)->version)->toBe(1);
})->with(['create', 'update', 'deactivate']);

test('RN-ASS-003: the site sees only active and visible plans, cheapest first, with their limits', function (): void {
    PlanInput::create(['name' => 'Rede', 'priceCents' => 59990, 'maxProfessionals' => null, 'maxUsers' => null, 'maxExamStorageGb' => null]);
    $essential = PlanInput::create();
    PlanInput::create(['name' => 'Básico']);
    PlanInput::create(['name' => 'Negociado', 'priceCents' => 100, 'visibleOnSite' => false]);
    $off = PlanInput::create(['name' => 'Antigo', 'priceCents' => 100]);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($off, false));
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($essential, PlanInput::data(['priceCents' => 29990]), 1));

    expect(array_map(
        static fn (SitePlan $p): array => [$p->name, $p->priceCents, $p->billingPeriod, $p->maxProfessionals, $p->maxUsers, $p->maxExamStorageGb],
        app(SitePlans::class)->all(),
    ))->toBe([
        ['Básico', 19990, 'monthly', 2, 5, 20],
        ['Essencial', 29990, 'monthly', 2, 5, 20],
        ['Rede', 59990, 'monthly', null, null, null],
    ]);
});

test('RN-ASS-003: the application of the clinics cannot read the plans behind the view', function (string $table): void {
    expect(fn () => DB::table($table)->count())->toThrow(QueryException::class, 'permission denied');
})->with(['subscriptions.plans', 'subscriptions.plan_versions', 'subscriptions.subscriptions', 'subscriptions.backoffice_subscriptions']);

test('RN-ASS-006: not even the backoffice deletes a plan or changes a version', function (string $sql): void {
    PlanInput::create();

    expect(fn () => DB::connection('pgsql_backoffice')->statement($sql))->toThrow(QueryException::class, 'permission denied');
})->with([
    'delete from subscriptions.plans',
    'delete from subscriptions.plan_versions',
    'update subscriptions.plan_versions set price_cents = 1',
    'delete from subscriptions.subscriptions',
]);
