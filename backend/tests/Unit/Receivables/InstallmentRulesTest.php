<?php

declare(strict_types=1);

use OdontoApp\Receivables\Contracts\InstallmentSchedules;
use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\InstallmentSchedule;
use OdontoApp\Receivables\Domain\Accounts\InstallmentStatus;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/* The installment rules of the financial module (PRD-006 §3.1), without the database. */

mutates(InstallmentSchedule::class, InstallmentLine::class, Installment::class, PaymentMethod::class, PlanAccount::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->day = fn (string $date): DateTimeImmutable => new DateTimeImmutable($date, $this->clock->timeZone());
    $this->dates = static fn (array $dates): array => array_map(static fn (DateTimeImmutable $date): string => $date->format('Y-m-d'), $dates);
    $this->failure = static function (callable $call): array {
        try {
            $call();
        } catch (DomainException $error) {
            return [$error->errorCode, array_map(static fn (Violation $v): array => [$v->code, $v->field], $error->violations)];
        }

        throw new LogicException('Expected a DomainException.');
    };
    $this->line = fn (int $cents, string $due = '2027-01-10', PaymentMethod $method = PaymentMethod::Pix): InstallmentLine => new InstallmentLine(new Money($cents), ($this->day)($due), $method);
});

test('RN-FIN-001: the cents left over by the split go to the first installment; the sum is always the value (CA-FIN-001)', function (): void {
    $amounts = static fn (int $total, int $count): array => array_map(
        static fn (InstallmentLine $line): int => $line->amount->cents,
        InstallmentSchedule::propose(new Money($total), $count, new DateTimeImmutable('2027-01-10'), PaymentMethod::Pix),
    );

    expect($amounts(10000, 3))->toBe([3334, 3333, 3333])
        ->and($amounts(10000, 1))->toBe([10000])
        ->and($amounts(41152, 24))->toBe([1730, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714, 1714])
        ->and(array_sum($amounts(41152, 24)))->toBe(41152)
        ->and($amounts(2, 3))->toBe([2, 0, 0])
        ->and($amounts(0, 2))->toBe([0, 0]);
});

test('RN-FIN-002: monthly on the day of the first, or on the last day of a shorter month, leap years included (CA-FIN-003)', function (): void {
    expect(($this->dates)(InstallmentSchedule::dueDates(($this->day)('2027-01-31'), 4)))->toBe(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'])
        ->and(($this->dates)(InstallmentSchedule::dueDates(($this->day)('2028-01-30'), 3)))->toBe(['2028-01-30', '2028-02-29', '2028-03-30'])
        ->and(($this->dates)(InstallmentSchedule::dueDates(($this->day)('2026-11-15'), 3)))->toBe(['2026-11-15', '2026-12-15', '2027-01-15'])
        ->and(($this->dates)(InstallmentSchedule::dueDates(($this->day)('2027-03-31'), 1)))->toBe(['2027-03-31'])
        ->and(InstallmentSchedule::dueDates(($this->day)('2027-01-31'), 2)[1]->getTimezone()->getName())->toBe('America/Sao_Paulo');
});

test('RN-FIN-006: from 1 to 24 installments (CA-FIN-006)', function (): void {
    $propose = fn (int $count): array => InstallmentSchedule::propose(new Money(10000), $count, ($this->day)('2027-01-10'), PaymentMethod::Pix);

    expect($propose(24))->toHaveCount(24)
        ->and($propose(1))->toHaveCount(1)
        ->and(($this->failure)(static fn () => $propose(25)))->toBe(['INSTALLMENTS_COUNT_INVALID', [['INSTALLMENTS_COUNT_INVALID', 'installments_count']]])
        ->and(($this->failure)(static fn () => $propose(0)))->toBe(['INSTALLMENTS_COUNT_INVALID', [['INSTALLMENTS_COUNT_INVALID', 'installments_count']]]);
});

test('RN-FIN-003: the installments typed must sum the value exactly, from 1 to 24, and a down payment needs a value (CA-FIN-002, RN-FIN-004)', function (): void {
    $check = static fn (int $total, array $lines, bool $down = false) => InstallmentSchedule::check(new Money($total), $lines, $down);

    $check(10000, [($this->line)(5000), ($this->line)(5000)]);
    $check(10000, [($this->line)(1), ($this->line)(9999)], true);
    $check(0, [($this->line)(0)]);

    expect(($this->failure)(fn () => $check(10000, [($this->line)(5000), ($this->line)(4999)])))->toBe(['VALIDATION_FAILED', [['INSTALLMENTS_TOTAL_MISMATCH', 'installments']]])
        ->and(($this->failure)(fn () => $check(10000, [($this->line)(5000), ($this->line)(5001)])))->toBe(['VALIDATION_FAILED', [['INSTALLMENTS_TOTAL_MISMATCH', 'installments']]])
        ->and(($this->failure)(fn () => $check(0, [($this->line)(0)], true)))->toBe(['VALIDATION_FAILED', [['DOWN_PAYMENT_INVALID', 'down_payment']]])
        ->and(($this->failure)(fn () => $check(10000, [], true)))->toBe(['VALIDATION_FAILED', [['INSTALLMENTS_COUNT_INVALID', 'installments'], ['INSTALLMENTS_TOTAL_MISMATCH', 'installments'], ['DOWN_PAYMENT_INVALID', 'down_payment']]])
        ->and(($this->failure)(fn () => $check(2500, array_fill(0, 25, ($this->line)(100)))))->toBe(['VALIDATION_FAILED', [['INSTALLMENTS_COUNT_INVALID', 'installments']]]);

    $check(2400, array_fill(0, 24, ($this->line)(100)));
});

test('RN-FIN-005: the seven payment methods, the same in the contract; an installment is never negative', function (): void {
    expect(array_map(static fn (PaymentMethod $method): string => $method->value, PaymentMethod::cases()))->toBe(InstallmentSchedules::PAYMENT_METHODS)
        ->and(PaymentMethod::fromInput('boleto'))->toBe(PaymentMethod::Boleto)
        ->and(($this->failure)(static fn () => PaymentMethod::fromInput(null)))->toBe(['PAYMENT_METHOD_REQUIRED', []])
        ->and(($this->failure)(static fn () => PaymentMethod::fromInput('Pix')))->toBe(['PAYMENT_METHOD_INVALID', []])
        ->and(($this->failure)(fn () => ($this->line)(-1)))->toBe(['INSTALLMENT_AMOUNT_INVALID', []])
        ->and(($this->line)(0)->amount->cents)->toBe(0);
});

test('RN-FIN-004: the account opens with the installments numbered, the first one paid on approval when there is a down payment (RN-FIN-021)', function (): void {
    $ids = 0;
    $newId = static function () use (&$ids): Uuid {
        $ids++;

        return new Uuid(sprintf('0193f000-0000-7000-8000-%012d', $ids));
    };
    $plan = new Uuid('0193f000-0000-7000-8000-100000000000');
    $by = new Uuid('0193f000-0000-7000-8000-200000000000');
    $open = fn (bool $down): PlanAccount => PlanAccount::open($plan, $plan, $plan, '2026-001', $by, $plan, new Money(10000), ($this->day)('2026-12-24'), $by, [($this->line)(4000, '2026-12-24', PaymentMethod::Cash), ($this->line)(6000)], $down, $newId, $this->clock->now());

    $account = $open(true);
    [$first, $second] = $account->installments();
    expect([$first->number, $second->number])->toBe([1, 2])
        ->and($first->payments)->toHaveCount(1)
        ->and($first->payments[0])->toEqual(new Payment(new Uuid('0193f000-0000-7000-8000-000000000001'), new Money(4000), ($this->day)('2026-12-24'), PaymentMethod::Cash, $by, $this->clock->now()))
        ->and($first->id->value)->toBe('0193f000-0000-7000-8000-000000000002')
        ->and($first->status())->toBe(InstallmentStatus::Paid)
        ->and($second->payments)->toBe([])
        ->and($second->status())->toBe(InstallmentStatus::Open)
        ->and($account->paid()->cents)->toBe(4000)
        ->and($account->openAmount()->cents)->toBe(6000)
        ->and($account->version())->toBe(0);

    $none = $open(false);
    expect($none->paid()->cents)->toBe(0)
        ->and($none->installments()[0]->payments)->toBe([])
        ->and(($this->failure)(fn () => PlanAccount::open($plan, $plan, $plan, '2026-001', $by, $plan, new Money(10000), ($this->day)('2026-12-24'), $by, [($this->line)(9000)], false, $newId, $this->clock->now())))
        ->toBe(['VALIDATION_FAILED', [['INSTALLMENTS_TOTAL_MISMATCH', 'installments']]]);
});

test('RN-FIN-013: an installment partly paid keeps its balance; RN-FIN-020: overdue only while not settled and after its due date', function (): void {
    $payment = fn (int $cents): Payment => new Payment(new Uuid('0193f000-0000-7000-8000-000000000009'), new Money($cents), ($this->day)('2027-01-05'), PaymentMethod::Pix, new Uuid('0193f000-0000-7000-8000-000000000008'), $this->clock->now());
    $installment = fn (array $payments): Installment => new Installment(new Uuid('0193f000-0000-7000-8000-000000000007'), 1, ($this->line)(41152, '2027-01-10'), false, $payments);

    $partly = $installment([$payment(20000)]);
    expect($partly->status())->toBe(InstallmentStatus::PartiallyPaid)
        ->and($partly->paid()->cents)->toBe(20000)
        ->and($partly->balance()->cents)->toBe(21152)
        ->and($partly->isOverdue(($this->day)('2027-01-10')))->toBeFalse()
        ->and($partly->isOverdue(($this->day)('2027-01-11')))->toBeTrue();

    $paid = $installment([$payment(20000), $payment(21152)]);
    expect($paid->status())->toBe(InstallmentStatus::Paid)
        ->and($paid->balance()->cents)->toBe(0)
        ->and($paid->isOverdue(($this->day)('2027-02-01')))->toBeFalse()
        ->and($installment([])->status())->toBe(InstallmentStatus::Open);
});
