<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Subscriptions\Application\ShowSubscription\ShowSubscription;
use OdontoApp\Subscriptions\Contracts\Accounts\AccountSubscriptions;
use OdontoApp\Subscriptions\Contracts\Accounts\SubscriptionPlans;
use OdontoApp\Subscriptions\Infrastructure\Persistence\PostgresHiredPlans;
use OdontoApp\Subscriptions\Interfaces\Http\Controllers\SubscriptionController;
use Tests\Support\Backoffice\AsOperator;
use Tests\Support\Backoffice\OnBackofficeRole;
use Tests\Support\Clinics\ClinicInput;
use Tests\Support\IdentityAccess\IdentityInput;
use Tests\Support\Isolation\CrossTenantProbe;
use Tests\Support\Subscriptions\InvoiceInput;
use Tests\Support\Subscriptions\PlanInput;
use Tests\Support\Tenancy\InTenant;

/* The plan hired and the next invoice, as the titular sees them (RN-ASS-072). */

mutates(ShowSubscription::class, PostgresHiredPlans::class, SubscriptionController::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2027-03-01 12:00:00', 'UTC');
    $this->app->instance(Clock::class, $this->clock);
    IdentityInput::mailer();
    $this->account = IdentityInput::account();
    $this->clinic = $this->account['clinic'];
    $this->maria = $this->account['user'];
    $this->as = fn (Uuid $user) => $this->actingAs(CrossTenantProbe::sessionUser($user));
    $this->show = fn (?Uuid $user = null): mixed => ($this->as)($user ?? $this->maria)->getJson('/api/v1/subscription')->assertOk()->json('data');
});

test('RN-ASS-072: the titular sees the plan, its price and the day of the next invoice', function (): void {
    $plan = PlanInput::hire($this->clinic);

    expect(($this->show)())->toBe([
        'plan_id' => $plan->value,
        'plan_name' => 'Essencial',
        'price_cents' => 19990,
        'billing_period' => 'monthly',
        'new_price' => null,
        'next_invoice_on' => '2027-05-01',
    ]);
});

test('RN-ASS-025: an account without a plan has none to show', function (): void {
    expect(($this->show)())->toBeNull();
});

test('RN-ASS-005: the price is the one of the next invoice, and one announced for later comes apart', function (): void {
    $plan = PlanInput::hire($this->clinic);
    $this->clock->setTo('2027-04-15 12:00:00');
    PlanInput::manage(static fn (SubscriptionPlans $plans): int => $plans->update($plan, PlanInput::data(['priceCents' => 24990]), PlanInput::find($plan)->version));

    // A new version of the plan does not touch who hired the old one.
    expect(($this->show)())->toMatchArray(['price_cents' => 19990, 'new_price' => null]);

    AsOperator::run(fn () => OnBackofficeRole::run(fn () => app(AccountSubscriptions::class)->moveToCurrentVersion($this->clinic)));
    expect(($this->show)())->toMatchArray(['price_cents' => 19990, 'new_price' => ['price_cents' => 24990, 'from' => '2027-05-15'], 'next_invoice_on' => '2027-05-01']);

    // The invoice of May went out with the old price; the next one takes the new.
    $this->clock->setTo('2027-05-01 12:00:00');
    InvoiceInput::issueDue();
    expect(InvoiceInput::last($this->clinic)->priceCents)->toBe(19990)
        ->and(($this->show)())->toMatchArray(['price_cents' => 24990, 'new_price' => null, 'next_invoice_on' => '2027-06-01']);
});

test('RN-ASS-072: only the titular sees the subscription, whatever the permissions of the others', function (): void {
    PlanInput::hire($this->clinic);
    $joana = IdentityInput::collaboratorOf($this->clinic, $this->maria);

    ($this->as)($joana)->getJson('/api/v1/subscription')->assertForbidden()->assertJsonPath('code', 'SUBSCRIPTION_TITULAR_ONLY');
});

test('ADR-0004: each clinic reads only the plan it hired', function (): void {
    $other = CrossTenantProbe::account(ClinicInput::OTHER_CNPJ, 'ana.maria@consultorio.example');
    PlanInput::hire($this->clinic);
    $secret = PlanInput::hire($other['clinic'], ['name' => 'Sob medida', 'priceCents' => 9990, 'visibleOnSite' => false]);
    $names = static fn (): array => DB::table(PostgresHiredPlans::VIEW)->distinct()->pluck('name')->all();

    expect(($this->show)()['plan_name'])->toBe('Essencial')
        ->and(($this->show)($other['user'])['plan_id'])->toBe($secret->value)
        ->and(InTenant::run($this->clinic, $names))->toBe(['Essencial'])
        ->and($names())->toBe([]);
});
