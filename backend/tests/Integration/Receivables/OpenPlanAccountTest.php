<?php

declare(strict_types=1);

use OdontoApp\Receivables\Application\Accounts\OpenPlanAccount;
use OdontoApp\Receivables\Domain\Accounts\PlanAccountRepository;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Messaging\EventSubscriptions;
use OdontoApp\Shared\Infrastructure\Messaging\InboxGuard;
use OdontoApp\TreatmentPlans\Contracts\Events\V1\TreatmentPlanApproved;
use Tests\Support\Tenancy\InTenant;

/*
 * The financial module opens the installments of an approved plan once, even
 * when treatment_plans.plan_approved.v1 arrives again (CA-FIN-004, rule 6).
 */

mutates(OpenPlanAccount::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo'));
    $this->clinic = Uuid::generate(app(Clock::class));
    $this->plan = Uuid::generate(app(Clock::class));
    $this->user = Uuid::generate(app(Clock::class));
    $this->event = fn (array $payload = []): TreatmentPlanApproved => new TreatmentPlanApproved(
        Uuid::generate(app(Clock::class)),
        app(Clock::class)->now(),
        $this->plan,
        Uuid::generate(app(Clock::class)),
        '2026-001',
        $this->user,
        Uuid::generate(app(Clock::class)),
        10000,
        '2026-12-24',
        $this->user,
        'pix',
        false,
        [
            ['number' => 1, 'amount_cents' => 3334, 'due_date' => '2026-12-24', 'payment_method' => 'pix'],
            ['number' => 2, 'amount_cents' => 3333, 'due_date' => '2027-01-24', 'payment_method' => 'pix'],
            ['number' => 3, 'amount_cents' => 3333, 'due_date' => '2027-02-24', 'payment_method' => 'cash'],
        ],
    );
    $this->message = fn (TreatmentPlanApproved $event, array $payload = []): IntegrationMessage => new IntegrationMessage($event->eventId(), TreatmentPlanApproved::name(), $this->clinic, $event->occurredAt(), [...$event->payload(), ...$payload]);
    $this->deliver = fn (IntegrationMessage $message): bool => InTenant::run($this->clinic, static fn (): bool => app(InboxGuard::class)->handle(
        OpenPlanAccount::class,
        $message,
        static fn () => app(OpenPlanAccount::class)->handle($message),
    ));
    $this->account = fn () => InTenant::run($this->clinic, fn () => app(PlanAccountRepository::class)->find($this->plan));
});

test('CA-FIN-004: the same treatment_plans.plan_approved.v1 processed twice opens the installments once (RN-FIN-001)', function (): void {
    expect(app(EventSubscriptions::class)->consumersOf(TreatmentPlanApproved::name()))->toBe([OpenPlanAccount::class]);

    $message = ($this->message)(($this->event)());
    expect(($this->deliver)($message))->toBeTrue()
        ->and(($this->deliver)($message))->toBeFalse();

    $account = ($this->account)();
    expect($account->installments())->toHaveCount(3)
        ->and(array_map(static fn ($i): array => [$i->number, $i->line->amount->cents, $i->line->dueDate->format('Y-m-d'), $i->line->method->value], $account->installments()))->toBe([
            [1, 3334, '2026-12-24', 'pix'],
            [2, 3333, '2027-01-24', 'pix'],
            [3, 3333, '2027-02-24', 'cash'],
        ])
        ->and($account->clinicId()->equals($this->clinic))->toBeTrue()
        ->and($account->planNumber())->toBe('2026-001')
        ->and($account->approvedOn()->format('Y-m-d'))->toBe('2026-12-24')
        ->and($account->total()->cents)->toBe(10000)
        ->and($account->version())->toBe(1);

    expect(($this->deliver)(($this->message)(($this->event)())))->toBeTrue()
        ->and(($this->account)()->installments())->toHaveCount(3);
});

test('CA-FIN-004: a broken event opens nothing and is tried again on the next delivery', function (): void {
    $event = ($this->event)();

    expect(fn () => ($this->deliver)(($this->message)($event, ['total_cents' => 'cem'])))->toThrow(UnexpectedValueException::class)
        ->and(($this->account)())->toBeNull()
        ->and(fn () => ($this->deliver)(($this->message)($event, ['approved_on' => '24/12/2026'])))->toThrow(UnexpectedValueException::class)
        ->and(fn () => ($this->deliver)(($this->message)($event, ['plan_id' => null])))->toThrow(UnexpectedValueException::class)
        ->and(fn () => ($this->deliver)(($this->message)($event, ['down_payment' => 'sim'])))->toThrow(UnexpectedValueException::class)
        ->and(fn () => ($this->deliver)(($this->message)($event, ['installments' => 'três'])))->toThrow(UnexpectedValueException::class)
        ->and(fn () => ($this->deliver)(($this->message)($event, ['installments' => ['primeira']])))->toThrow(UnexpectedValueException::class)
        ->and(($this->account)())->toBeNull()
        ->and(($this->deliver)(($this->message)($event)))->toBeTrue()
        ->and(($this->account)())->not->toBeNull();
});
