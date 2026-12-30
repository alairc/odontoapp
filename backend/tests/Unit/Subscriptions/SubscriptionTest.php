<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlan;
use OdontoApp\Subscriptions\Domain\Subscription\Subscription;
use OdontoApp\Subscriptions\Domain\ValueObject\TrialPeriod;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\PlanInput;

mutates(Subscription::class, TrialPeriod::class);

beforeEach(function (): void {
    $this->at = static fn (string $time): DateTimeImmutable => new DateTimeImmutable($time, new DateTimeZone('America/Sao_Paulo'));
    $this->plan = SubscriptionPlan::create(new Uuid('01936c00-0000-7000-8000-000000000001'), PlanInput::definition(), ($this->at)('2026-01-01'));
    $this->start = fn (string $approved, ?string $now = null, bool $hadTrial = false): Subscription => Subscription::start(
        new Uuid('01936c00-0000-7000-8000-000000000002'),
        new Uuid('01936c00-0000-7000-8000-000000000003'),
        $this->plan,
        ($this->at)($approved),
        ($this->at)($now ?? $approved),
        '11222333000181',
        $hadTrial,
    );
});

test('CA-ASS-002: approved on 01/03, the trial goes until 30/04 and the first cycle starts on 01/05 (RN-ASS-040)', function (string $time): void {
    $subscription = ($this->start)("2027-03-01 {$time}");

    expect($subscription->trial()->endsOn->format('Y-m-d H:i e'))->toBe('2027-04-30 00:00 UTC')
        ->and($subscription->firstCycleOn()->format('Y-m-d'))->toBe('2027-05-01')
        ->and($subscription->planVersion())->toBe(1)
        ->and($subscription->planId()->value)->toBe($this->plan->id()->value);
})->with(['first minute' => '00:00', 'last minute, already the next day in UTC' => '23:59']);

test('RN-ASS-040: the last day is still trial, the next one is not', function (): void {
    $trial = ($this->start)('2027-03-01 10:00')->trial();

    expect($trial->includes(($this->at)('2027-04-30 23:59')))->toBeTrue()
        ->and($trial->includes(($this->at)('2027-05-01 00:00')))->toBeFalse();
});

test('RN-ASS-025: an account older than the trial starts its first cycle on the day it gets the plan', function (): void {
    $late = ($this->start)('2026-01-10 10:00', '2026-12-30 15:00');
    $during = ($this->start)('2026-12-01 10:00', '2026-12-30 15:00');

    expect($late->trial()->endsOn->format('Y-m-d'))->toBe('2026-03-11')
        ->and($late->firstCycleOn()->format('Y-m-d H:i e'))->toBe('2026-12-30 00:00 UTC')
        ->and($during->trial()->endsOn->format('Y-m-d'))->toBe('2027-01-30')
        ->and($during->firstCycleOn()->format('Y-m-d'))->toBe('2027-01-31');
});

test('CA-ASS-006: a document that already had a trial starts without one, and the first cycle is today (RN-ASS-041)', function (): void {
    $first = ($this->start)('2027-03-01 10:00');
    $again = ($this->start)('2027-09-01 23:30', hadTrial: true);

    expect($first->trialDocument())->toBe('11222333000181')
        ->and($again->trialDocument())->toBeNull()
        ->and($again->trial()->endsOn->format('Y-m-d'))->toBe('2027-08-31')
        ->and($again->trial()->includes(($this->at)('2027-09-01 23:30')))->toBeFalse()
        ->and($again->firstCycleOn()->format('Y-m-d'))->toBe('2027-09-01');
});

test('RN-ASS-006: a deactivated plan takes no new account', function (): void {
    $this->plan->changeAvailability(false, ($this->at)('2026-12-30'));

    expect(Violated::error(fn () => ($this->start)('2026-12-30 10:00')))
        ->errorCode->toBe('SUBSCRIPTION_PLAN_UNAVAILABLE')
        ->kind->toBe(ErrorKind::BusinessRule);
});

test('RN-ASS-005: the subscription takes the version of the day it starts', function (): void {
    $this->plan->edit(PlanInput::definition(['priceCents' => 24990]), ($this->at)('2026-12-29'));

    expect(($this->start)('2026-12-30 10:00')->planVersion())->toBe(2);
});

test('RN-ASS-043: the trial is extended to a later day, and the first cycle goes with it', function (): void {
    $subscription = ($this->start)('2027-03-01 10:00');
    $now = ($this->at)('2027-04-30 23:59');

    $subscription->extendTrial(new DateTimeImmutable('2027-05-01'), $now);

    expect($subscription->trial()->endsOn->format('Y-m-d'))->toBe('2027-05-01')
        ->and($subscription->firstCycleOn()->format('Y-m-d'))->toBe('2027-05-02')
        ->and($subscription->updatedAt())->toBe($now);
});

test('RN-ASS-043: the new end comes after the current one', function (string $day): void {
    $subscription = ($this->start)('2027-03-01 10:00');
    $extend = fn () => $subscription->extendTrial(new DateTimeImmutable($day), ($this->at)('2027-03-10'));

    expect(Violated::fields($extend))->toBe([['TRIAL_END_NOT_LATER', 'trial_ends_on']])
        ->and(Violated::error($extend)->getMessage())->toBe('A nova data precisa ser depois de 30/04/2027.')
        ->and($subscription->trial()->endsOn->format('Y-m-d'))->toBe('2027-04-30');
})->with(['2027-04-30', '2027-04-01']);

test('RN-ASS-043: a trial that ended is not extended', function (): void {
    $subscription = ($this->start)('2027-03-01 10:00');

    expect(Violated::error(fn () => $subscription->extendTrial(new DateTimeImmutable('2027-06-30'), ($this->at)('2027-05-01 00:00'))))
        ->errorCode->toBe('TRIAL_ENDED')
        ->kind->toBe(ErrorKind::Conflict);
});
