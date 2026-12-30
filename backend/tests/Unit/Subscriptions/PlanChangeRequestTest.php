<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlan;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeRequest;
use OdontoApp\Subscriptions\Domain\PlanChange\PlanChangeStatus;
use OdontoApp\Subscriptions\Domain\PlanChange\RequestedPlan;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\PlanInput;

/* The request to change plans and its effect on the subscription (RN-ASS-070, RN-ASS-071). */

mutates(PlanChangeRequest::class, RequestedPlan::class, Subscription::class);

beforeEach(function (): void {
    $this->id = static fn (int $n): Uuid => new Uuid(sprintf('01936c00-0000-7000-8000-%012d', $n));
    $this->approved = new DateTimeImmutable('2027-03-01 09:00:00', new DateTimeZone('America/Sao_Paulo'));
    $this->plan = fn (int $id, array $data = []): SubscriptionPlan => SubscriptionPlan::create(($this->id)($id), PlanInput::definition($data), $this->approved);
    $this->essential = ($this->plan)(1);
    $this->subscription = Subscription::start(($this->id)(10), ($this->id)(20), $this->essential, $this->approved, $this->approved, '11222333000181', false);
    $this->ask = fn (int $plan): PlanChangeRequest => PlanChangeRequest::ask(
        ($this->id)(30), $this->subscription, new RequestedPlan(($this->id)($plan), 3, 'Clínica', Money::fromCents(39990), BillingPeriod::Monthly), 512, ($this->id)(40), $this->approved,
    );
});

test('RN-ASS-070: the request keeps the plan of the account and the version the titular saw', function (): void {
    $request = ($this->ask)(2);

    expect($request->status())->toBe(PlanChangeStatus::Open)
        ->and($request->decidedAt())->toBeNull()
        ->and($request->clinicId()->value)->toBe(($this->id)(20)->value)
        ->and([$request->fromPlanId()->value, $request->fromVersion()])->toBe([($this->id)(1)->value, 1])
        ->and([$request->plan()->planId->value, $request->plan()->version])->toBe([($this->id)(2)->value, 3])
        ->and([$request->examStorageBytes(), $request->requestedBy()->value, $request->requestedAt()])->toBe([512, ($this->id)(40)->value, $this->approved]);
});

test('RN-ASS-070: the plan the account already has cannot be asked for', function (): void {
    expect(Violated::fields(fn () => ($this->ask)(1)))->toBe([['PLAN_CHANGE_SAME_PLAN', 'plan_id']]);
});

test('RN-ASS-070: only an open request is decided, once', function (string $decision, PlanChangeStatus $status, ?string $reason): void {
    $request = ($this->ask)(2);
    $now = $this->approved->modify('+1 day');
    $act = static fn (string $how) => $how === 'reject' ? $request->reject('Preço em revisão', $now) : $request->{$how}($now);
    $act($decision);

    expect([$request->status(), $request->decidedAt(), $request->rejectionReason()])->toBe([$status, $now, $reason]);

    foreach (['confirm', 'reject', 'replace'] as $again) {
        $error = Violated::error(static fn () => $act($again));
        expect([$error->errorCode, $error->kind])->toBe(['PLAN_CHANGE_NOT_OPEN', ErrorKind::Conflict]);
    }

    expect([$request->status(), $request->rejectionReason()])->toBe([$status, $reason]);
})->with([
    ['confirm', PlanChangeStatus::Confirmed, null],
    ['reject', PlanChangeStatus::Rejected, 'Preço em revisão'],
    ['replace', PlanChangeStatus::Replaced, null],
]);

test('RN-ASS-071: the new plan bills from the next cycle, whose day does not change', function (): void {
    $now = $this->approved->modify('+5 days');
    $this->subscription->changePlan(($this->plan)(2, ['billingPeriod' => 'yearly']), 3, $now);

    expect([$this->subscription->planId()->value, $this->subscription->planVersion(), $this->subscription->billedVersion()])->toBe([($this->id)(2)->value, 3, 3])
        ->and($this->subscription->versionBilledOn($now))->toBe(3)
        ->and($this->subscription->nextCycleOn()->format('Y-m-d'))->toBe('2027-05-01')
        ->and($this->subscription->trial()->endsOn->format('Y-m-d'))->toBe('2027-04-30')
        ->and($this->subscription->updatedAt())->toBe($now);
});

test('RN-ASS-071: a price held for 30 days goes away with the change, because the titular asked for it', function (): void {
    $this->essential->edit(PlanInput::definition(['priceCents' => 29990]), $this->approved);
    $this->subscription->moveToCurrentVersion($this->essential, $this->approved);
    $this->subscription->changePlan(($this->plan)(2), 1, $this->approved);

    expect($this->subscription->newPriceFrom())->toBeNull()
        ->and($this->subscription->versionBilledOn($this->approved))->toBe(1);
});

test('RN-ASS-006: a plan deactivated after the request takes no account', function (): void {
    $off = ($this->plan)(2);
    $off->changeAvailability(false, $this->approved);

    expect(Violated::error(fn () => $this->subscription->changePlan($off, 1, $this->approved))->errorCode)->toBe('SUBSCRIPTION_PLAN_UNAVAILABLE')
        ->and($this->subscription->planId()->value)->toBe(($this->id)(1)->value);
});
