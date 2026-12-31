<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Backoffice\Application\Accounts\CreateAccount;
use OdontoApp\Backoffice\Application\Accounts\DefineAccountPlan;
use OdontoApp\Backoffice\Application\Accounts\ExtendAccountTrial;
use OdontoApp\Backoffice\Application\Accounts\GetAccount;
use OdontoApp\Backoffice\Application\Accounts\ListAccounts;
use OdontoApp\Backoffice\Application\Port\OperatorRepository;
use OdontoApp\Backoffice\Domain\Operator;
use OdontoApp\Backoffice\Domain\ValueObject\OperatorPasswordHash;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Email;
use OdontoApp\Shared\Domain\ValueObject\PersonName;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ExtendTrial\ExtendTrial;
use OdontoApp\Subscriptions\Application\StartSubscription\StartSubscription;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscription;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Accounts\PostgresAccountSubscriptions;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresSubscriptionRepository;
use Tests\Support\Backoffice\AccountInput;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Backoffice\Operators;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/*
 * The plan and the trial of an account, from the backoffice use cases to the
 * tables under RLS (RN-ASS-005, RN-ASS-025, RN-ASS-040, RN-ASS-043).
 */

mutates(
    StartSubscription::class,
    ExtendTrial::class,
    AccountSubscription::class,
    PostgresAccountSubscriptions::class,
    PostgresSubscriptionRepository::class,
    CreateAccount::class,
    DefineAccountPlan::class,
    ExtendAccountTrial::class,
    GetAccount::class,
    ListAccounts::class,
);

beforeEach(function (): void {
    // 01/03/2027, 23h30 in São Paulo: already 02/03 in UTC.
    $this->clock = new FrozenClock('2027-03-02 02:30:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    // The backoffice audit points to the operator who acted.
    app(OperatorRepository::class)->add(Operator::create(new Uuid(AsOperator::ID), new Email(Operators::EMAIL), new PersonName('Helena Prado'), new OperatorPasswordHash('$argon2id$provisoria'), $this->clock->now()));

    $this->bo = static fn (callable $work): mixed => AsOperator::run(static fn (): mixed => OnBackofficeRole::run($work));
    $this->account = fn (?Uuid $plan = null, array $contractor = [], array $profile = [], string $email = IdentityInput::TITULAR_EMAIL): Uuid => AsOperator::run(
        static fn (): Uuid => AccountInput::create(AccountInput::contractor($contractor), AccountInput::profile($profile), AccountInput::titular(['email' => $email]), $plan),
    );
    $this->of = fn (Uuid $clinic): ?AccountSubscription => ($this->bo)(fn () => app(AccountSubscriptions::class)->of([$clinic]))[$clinic->value] ?? null;
    $this->extend = fn (Uuid $clinic, string $day, string $reason = 'Negociação comercial') => ($this->bo)(fn () => app(ExtendAccountTrial::class)->handle($clinic, $day, $reason, AccountInput::IP));
    $this->audit = static fn (string $action): array => array_map(
        static fn (object $row): array => [$row->affected_clinic_id, $row->reason, json_decode($row->metadata, true)],
        DB::connection('pgsql_backoffice')->table('backoffice.audit_log')->where('action', $action)->get()->all(),
    );
});

test('RN-ASS-025: an account created in the backoffice hires the plan chosen, with 60 days in the calendar of the clinic (CA-ASS-002)', function (): void {
    $plan = PlanInput::create();
    $clinic = ($this->account)($plan);
    $subscription = ($this->of)($clinic);
    $tenantAudit = InTenant::run($clinic, fn () => DB::table('shared.audit_log')->where('action', 'subscriptions.subscription_started')->value('metadata'));

    expect($subscription)->not->toBeNull()
        ->and([$subscription->clinicId->value, $subscription->planId->value, $subscription->planName, $subscription->planVersion, $subscription->currentVersion])->toBe([$clinic->value, $plan->value, 'Essencial', 1, 1])
        ->and([$subscription->priceCents, $subscription->billingPeriod, $subscription->maxProfessionals, $subscription->maxUsers, $subscription->maxExamStorageGb])->toBe([19990, 'monthly', 2, 5, 20])
        ->and($subscription->trialEndsOn->format('Y-m-d'))->toBe('2027-04-30')
        ->and($subscription->firstCycleOn->format('Y-m-d'))->toBe('2027-05-01')
        ->and(json_decode($tenantAudit, true))->toEqual(['plan_id' => $plan->value, 'plan_version' => 1, 'trial_ends_on' => '2027-04-30'])
        ->and(($this->audit)('backoffice.account_plan_defined'))->toEqual([[$clinic->value, null, ['plan_id' => $plan->value]]])
        ->and(PlanInput::find($plan)->accounts)->toBe(1);
});

test('RN-ASS-025: an account needs an active plan, refused with the fields of the titular before the account exists', function (string $planId, string $code): void {
    $off = PlanInput::create();
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($off, false));

    $fields = Violated::fields(fn () => ($this->bo)(fn () => app(CreateAccount::class)->handle(
        AccountInput::contractor(), AccountInput::profile(), AccountInput::titular(['name' => '']), $planId === 'off' ? $off->value : $planId, AccountInput::IP,
    )));

    expect($fields)->toBe([['PERSON_NAME_REQUIRED', 'name'], [$code, 'plan_id']])
        ->and(($this->bo)(fn () => app(ListAccounts::class)->handle('', 1)->total))->toBe(0);
})->with([
    'none chosen' => [' ', 'SUBSCRIPTION_PLAN_REQUIRED'],
    'not an id' => ['essencial', 'SUBSCRIPTION_PLAN_UNAVAILABLE'],
    'unknown' => ['01936c00-0000-7000-8000-0000000000ff', 'SUBSCRIPTION_PLAN_UNAVAILABLE'],
    'deactivated' => ['off', 'SUBSCRIPTION_PLAN_UNAVAILABLE'],
]);

test('RN-ASS-025: when the plan is deactivated after the check, the account stays without plan and the titular is invited', function (): void {
    $plan = PlanInput::create();
    $this->app->bind(AccountSubscriptions::class, fn ($app) => new class($app->make(PostgresAccountSubscriptions::class), $plan) implements AccountSubscriptions
    {
        public function __construct(private PostgresAccountSubscriptions $real, private Uuid $plan) {}

        public function checkPlan(string $planId): Uuid
        {
            return $this->real->checkPlan($planId);
        }

        public function start(Uuid $clinicId, Uuid $planId, DateTimeImmutable $approvedAt): void
        {
            PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($this->plan, false));
            $this->real->start($clinicId, $planId, $approvedAt);
        }

        public function extendTrial(Uuid $clinicId, string $endsOn, string $reason): void {}

        public function moveToCurrentVersion(Uuid $clinicId): void {}

        public function outdated(Uuid $planId): array
        {
            return [];
        }

        public function of(array $clinicIds): array
        {
            return $this->real->of($clinicIds);
        }
    });

    $created = ($this->bo)(fn () => app(CreateAccount::class)->handle(AccountInput::contractor(), AccountInput::profile(), AccountInput::titular(), $plan->value, AccountInput::IP));
    $details = ($this->bo)(fn () => app(GetAccount::class)->handle($created->clinicId));

    expect($created->planFailure?->errorCode)->toBe('SUBSCRIPTION_PLAN_UNAVAILABLE')
        ->and($created->invitationFailure)->toBeNull()
        ->and($details->subscription)->toBeNull()
        ->and($details->inTrial)->toBeFalse()
        ->and($details->titular->email)->toBe(IdentityInput::TITULAR_EMAIL)
        ->and(($this->audit)('backoffice.account_plan_defined'))->toBe([]);
});

test('RN-ASS-005: the account stays in the version it hired; a new account takes the new one', function (): void {
    $plan = PlanInput::create();
    $first = ($this->account)($plan);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->update($plan, PlanInput::data(['priceCents' => 24990]), 1));
    $second = ($this->account)($plan, ['document' => ClinicInput::OTHER_CNPJ], [], 'outra@sorriso.example');
    $versions = PlanInput::manage(fn (SubscriptionPlans $plans): array => $plans->versions($plan));

    expect([($this->of)($first)->planVersion, ($this->of)($first)->currentVersion, ($this->of)($first)->priceCents])->toBe([1, 2, 19990])
        ->and([($this->of)($second)->planVersion, ($this->of)($second)->priceCents])->toBe([2, 24990])
        ->and(array_map(static fn ($v): array => [$v->number, $v->accounts], $versions))->toBe([[2, 1], [1, 1]])
        ->and(PlanInput::find($plan)->accounts)->toBe(2);
});

test('RN-ASS-006: a deactivated plan keeps the accounts it has', function (): void {
    $plan = PlanInput::create();
    $clinic = ($this->account)($plan);
    PlanInput::manage(fn (SubscriptionPlans $plans) => $plans->changeAvailability($plan, false));

    expect(($this->of)($clinic)->planName)->toBe('Essencial')
        ->and(PlanInput::find($plan)->accounts)->toBe(1);
});

test('RN-ASS-025: an account older than the plans is "sem plano" until an operator defines one', function (): void {
    $clinic = ClinicInput::register();
    $plan = PlanInput::create();
    $this->clock->advance('P100D');

    $before = ($this->bo)(fn () => app(ListAccounts::class)->handle('', 1))->items[0]->planName;
    ($this->bo)(fn () => app(DefineAccountPlan::class)->handle($clinic, $plan->value, AccountInput::IP));
    $after = ($this->bo)(fn () => app(ListAccounts::class)->handle('', 1))->items[0]->planName;
    $details = ($this->bo)(fn () => app(GetAccount::class)->handle($clinic));

    expect([$before, $after])->toBe([null, 'Essencial'])
        ->and($details->subscription->trialEndsOn->format('Y-m-d'))->toBe('2027-04-30')
        ->and($details->subscription->firstCycleOn->format('Y-m-d'))->toBe('2027-06-09')
        ->and($details->inTrial)->toBeFalse()
        ->and(($this->audit)('backoffice.account_plan_defined'))->toEqual([[$clinic->value, null, ['plan_id' => $plan->value]]]);
});

test('RN-ASS-025: an account has one subscription; a missing account has none', function (): void {
    $plan = PlanInput::create();
    $clinic = ($this->account)($plan);
    $define = fn (Uuid $account, string $planId) => Violated::error(fn () => ($this->bo)(fn () => app(DefineAccountPlan::class)->handle($account, $planId, AccountInput::IP)));
    $again = $define($clinic, $plan->value);
    $missing = $define(new Uuid('01936a00-0000-7000-8000-0000000000ff'), $plan->value);

    expect([$again->errorCode, $again->kind])->toBe(['SUBSCRIPTION_ALREADY_EXISTS', ErrorKind::Conflict])
        ->and([$missing->errorCode, $missing->kind])->toBe(['CLINIC_NOT_FOUND', ErrorKind::NotFound])
        ->and($define($clinic, '')->violations[0]->code)->toBe('SUBSCRIPTION_PLAN_REQUIRED');
});

test('RN-ASS-043: the operator extends the trial, with the reason in both trails', function (): void {
    $clinic = ($this->account)();

    ($this->extend)($clinic, '2027-05-31', '  Negociação comercial ');
    ($this->extend)($clinic, '2027-06-30');
    $tenantAudit = InTenant::run($clinic, fn () => DB::table('shared.audit_log')->where('action', 'subscriptions.trial_extended')->pluck('metadata')->map(static fn (string $m): array => json_decode($m, true))->all());

    expect(($this->of)($clinic)->trialEndsOn->format('Y-m-d'))->toBe('2027-06-30')
        ->and(($this->of)($clinic)->firstCycleOn->format('Y-m-d'))->toBe('2027-07-01')
        ->and($tenantAudit)->toEqualCanonicalizing([
            ['from' => '2027-04-30', 'to' => '2027-05-31', 'reason' => 'Negociação comercial'],
            ['from' => '2027-05-31', 'to' => '2027-06-30', 'reason' => 'Negociação comercial'],
        ])
        ->and(($this->audit)('backoffice.account_trial_extended')[0])->toEqual([$clinic->value, 'Negociação comercial', ['trial_ends_on' => '2027-05-31']]);
});

test('RN-ASS-043: the extension needs a reason, a real date and a trial still running', function (): void {
    $clinic = ($this->account)();
    $old = ClinicInput::register(ClinicInput::company(['document' => ClinicInput::OTHER_CNPJ]));
    $code = fn (Uuid $account, string $day, string $reason = 'Pedido'): string => Violated::error(fn () => ($this->extend)($account, $day, $reason))->errorCode;

    expect($code($clinic, '2027-05-31', ' '))->toBe('REASON_REQUIRED')
        ->and($code($clinic, ''))->toBe('TRIAL_END_INVALID')
        ->and($code($clinic, '2027-02-30'))->toBe('TRIAL_END_INVALID')
        ->and($code($clinic, '2027-04-30'))->toBe('TRIAL_END_NOT_LATER')
        ->and($code($old, '2027-05-31'))->toBe('SUBSCRIPTION_NOT_FOUND')
        ->and($code(new Uuid('01936a00-0000-7000-8000-0000000000ff'), '2027-05-31'))->toBe('CLINIC_NOT_FOUND');

    // 30/04, 23h59 in São Paulo: the last minute of the trial; one more and it is over.
    $this->clock->setTo('2027-05-01 02:59:00');
    expect(($this->bo)(fn () => app(GetAccount::class)->handle($clinic))->inTrial)->toBeTrue();

    $this->clock->setTo('2027-05-01 03:00:00');
    expect(($this->bo)(fn () => app(GetAccount::class)->handle($clinic))->inTrial)->toBeFalse()
        ->and($code($clinic, '2027-05-31'))->toBe('TRIAL_ENDED')
        ->and(($this->audit)('backoffice.account_trial_extended'))->toBe([]);
});

test('RN-ASS-040: the day of the approval is the one of the time zone of the clinic', function (): void {
    // 23h30 of 01/03 in São Paulo is 00h30 of 02/03 in Fernando de Noronha.
    $noronha = ($this->account)(null, [], ['timeZone' => 'America/Noronha']);

    expect(($this->of)($noronha)->trialEndsOn->format('Y-m-d'))->toBe('2027-05-01');

    // Midnight there is 02h00 UTC; in São Paulo it would still be the last day.
    $this->clock->setTo('2027-05-02 02:30:00');
    expect(($this->bo)(fn () => app(GetAccount::class)->handle($noronha))->inTrial)->toBeFalse();
});

test('RN-ASS-043: two extensions at the same time: the second is refused by the database', function (): void {
    $clinic = ($this->account)();

    ($this->bo)(fn () => InTenant::run($clinic, function (): void {
        $repository = app(PostgresSubscriptionRepository::class);
        $first = $repository->get();
        $second = $repository->get();
        $first->extendTrial(new DateTimeImmutable('2027-05-10'), $this->clock->now());
        $repository->save($first);
        $second->extendTrial(new DateTimeImmutable('2027-05-20'), $this->clock->now());

        expect(Violated::error(fn () => $repository->save($second))->errorCode)->toBe('VERSION_CONFLICT');
    }));
});

test('RN-IAM-001: inside the tenant of an account the backoffice role sees only its subscription', function (): void {
    $clinic = ($this->account)();
    ($this->account)(null, ['document' => ClinicInput::OTHER_CNPJ], [], 'outra@sorriso.example');

    $rows = ($this->bo)(fn () => InTenant::run($clinic, fn () => DB::table(PostgresSubscriptionRepository::TABLE)->pluck('clinic_id')->all()));
    $outside = ($this->bo)(fn () => DB::table(PostgresSubscriptionRepository::TABLE)->count());

    expect($rows)->toBe([$clinic->value])->and($outside)->toBe(0);
});

test('T-099: without an operator nobody defines a plan nor extends a trial', function (): void {
    $clinic = ($this->account)();
    $plan = PlanInput::create();
    $calls = [
        fn () => app(AccountSubscriptions::class)->start($clinic, $plan, $this->clock->now()),
        fn () => app(AccountSubscriptions::class)->extendTrial($clinic, '2027-05-31', 'x'),
        fn () => app(DefineAccountPlan::class)->handle($clinic, $plan->value, AccountInput::IP),
        fn () => app(ExtendAccountTrial::class)->handle($clinic, '2027-05-31', 'x', AccountInput::IP),
    ];

    foreach ($calls as $call) {
        expect(Violated::error(fn () => OnBackofficeRole::run($call))->kind)->toBe(ErrorKind::NotAllowed);
    }
});
