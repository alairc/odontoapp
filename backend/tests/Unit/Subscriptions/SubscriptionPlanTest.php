<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Domain\Plan\BillingPeriod;
use OdontoApp\Subscriptions\Domain\Plan\SubscriptionPlan;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanDefinition;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanLimits;
use OdontoApp\Subscriptions\Domain\ValueObject\PlanTerms;
use Tests\Support\IdentityAccess\Violated;
use Tests\Support\Subscriptions\PlanInput;

mutates(SubscriptionPlan::class, PlanDefinition::class, PlanTerms::class, PlanLimits::class);

beforeEach(function (): void {
    $this->now = new DateTimeImmutable('2026-12-30 12:00 UTC');
    $this->later = new DateTimeImmutable('2027-01-15 12:00 UTC');
    $this->plan = SubscriptionPlan::create(new Uuid('01936c00-0000-7000-8000-000000000001'), PlanInput::definition(), $this->now);
});

test('RN-ASS-002: a plan has name, description, price, period, limits, the site flag, and starts active at version 1', function (): void {
    expect($this->plan->name()->value)->toBe('Essencial')
        ->and($this->plan->description()->value)->toBe('Para consultórios com até dois dentistas.')
        ->and($this->plan->current()->number)->toBe(1)
        ->and($this->plan->current()->createdAt)->toBe($this->now)
        ->and($this->plan->current()->terms->price->cents)->toBe(19990)
        ->and($this->plan->current()->terms->period)->toBe(BillingPeriod::Monthly)
        ->and($this->plan->current()->terms->isFree())->toBeFalse()
        ->and($this->plan->isVisibleOnSite())->toBeTrue()
        ->and($this->plan->isActive())->toBeTrue()
        ->and($this->plan->createdAt())->toBe($this->now)
        ->and($this->plan->updatedAt())->toBe($this->now);
});

test('RN-ASS-002: every broken field of a plan comes at once', function (): void {
    expect(Violated::fields(fn () => PlanInput::definition([
        'name' => ' ', 'description' => str_repeat('a', 501), 'priceCents' => null, 'billingPeriod' => 'weekly',
        'maxProfessionals' => 0, 'maxUsers' => -1, 'maxExamStorageGb' => 1_000_000,
    ])))->toBe([
        ['TEXT_REQUIRED', 'name'],
        ['TEXT_TOO_LONG', 'description'],
        ['PLAN_PRICE_REQUIRED', 'price'],
        ['PLAN_PERIOD_INVALID', 'billing_period'],
        ['PLAN_LIMIT_INVALID', 'max_professionals'],
        ['PLAN_LIMIT_INVALID', 'max_users'],
        ['PLAN_LIMIT_INVALID', 'max_exam_storage_gb'],
    ]);
});

test('RN-ASS-002: the name fits in 60 characters and the price is never negative', function (): void {
    expect(PlanInput::definition(['name' => str_repeat('a', 60), 'description' => str_repeat('b', 500)])->name->value)->toHaveLength(60)
        ->and(Violated::fields(fn () => PlanInput::definition(['name' => str_repeat('a', 61)])))->toBe([['TEXT_TOO_LONG', 'name']])
        ->and(Violated::fields(fn () => PlanInput::definition(['priceCents' => -1])))->toBe([['PLAN_PRICE_INVALID', 'price']])
        ->and(PlanInput::definition(['priceCents' => 1])->terms->price->cents)->toBe(1);
});

test('RN-ASS-002: a price of zero is only for a plan out of the site', function (): void {
    expect(Violated::fields(fn () => PlanInput::definition(['priceCents' => 0])))->toBe([['PLAN_FREE_ON_SITE', 'price']])
        ->and(PlanInput::definition(['priceCents' => 0, 'visibleOnSite' => false])->terms->isFree())->toBeTrue();
});

test('RN-ASS-004: a limit goes from 1 to 999.999, and empty is unlimited', function (): void {
    $edges = PlanInput::definition(['maxProfessionals' => 1, 'maxUsers' => 999_999, 'maxExamStorageGb' => null])->terms->limits;

    expect($edges->professionals)->toBe(1)
        ->and($edges->users)->toBe(999_999)
        ->and($edges->examStorageGb)->toBeNull();
});

test('RN-ASS-005: another price, period or limit makes a new version', function (array $change): void {
    $this->plan->edit(PlanInput::definition($change), $this->later);

    expect($this->plan->current()->number)->toBe(2)
        ->and($this->plan->current()->createdAt)->toBe($this->later)
        ->and($this->plan->updatedAt())->toBe($this->later);
})->with([
    'price' => [['priceCents' => 21990]],
    'period' => [['billingPeriod' => 'yearly']],
    'dentists' => [['maxProfessionals' => 3]],
    'users' => [['maxUsers' => null]],
    'storage' => [['maxExamStorageGb' => 21]],
]);

test('RN-ASS-005: name, description and the site flag change without a new version', function (): void {
    $this->plan->edit(PlanInput::definition(['name' => 'Essencial Plus', 'description' => 'Outra descrição.', 'visibleOnSite' => false]), $this->later);

    expect($this->plan->current()->number)->toBe(1)
        ->and($this->plan->current()->createdAt)->toBe($this->now)
        ->and($this->plan->name()->value)->toBe('Essencial Plus')
        ->and($this->plan->description()->value)->toBe('Outra descrição.')
        ->and($this->plan->isVisibleOnSite())->toBeFalse()
        ->and($this->plan->updatedAt())->toBe($this->later);
});

test('RN-ASS-006: a plan is deactivated and made active again, once each', function (): void {
    expect(Violated::error(fn () => $this->plan->changeAvailability(true, $this->later))->getMessage())->toBe('Este plano já está ativo.');

    $this->plan->changeAvailability(false, $this->later);

    expect($this->plan->isActive())->toBeFalse()
        ->and($this->plan->updatedAt())->toBe($this->later)
        ->and(Violated::error(fn () => $this->plan->changeAvailability(false, $this->later)))
        ->errorCode->toBe('SUBSCRIPTION_PLAN_UNCHANGED')
        ->getMessage()->toBe('Este plano já está desativado.');

    $this->plan->changeAvailability(true, $this->later);
    expect($this->plan->isActive())->toBeTrue();
});
