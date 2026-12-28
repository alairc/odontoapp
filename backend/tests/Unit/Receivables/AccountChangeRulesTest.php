<?php

declare(strict_types=1);

use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\ValueObject\AccountCancellation;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Receivables\Domain\ValueObject\PaymentReversal;
use OdontoApp\Receivables\Domain\ValueObject\ReversalReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/*
 * What the changes of an approved plan do to its account (RN-PLA-030,
 * RN-PLA-033, RN-PLA-040), without the database: R$ 100,00 in 40 + 30 + 30,
 * the first one paid on approval.
 */

mutates(PlanAccount::class, Installment::class, AccountCancellation::class);

beforeEach(function (): void {
    $this->clock = new FrozenClock('2026-12-24 09:00:00', 'America/Sao_Paulo');
    $this->day = fn (string $date): DateTimeImmutable => new DateTimeImmutable($date, $this->clock->timeZone());
    $this->by = new Uuid('0193f000-0000-7000-8000-200000000000');
    $ids = 0;
    $this->newId = static function () use (&$ids): Uuid {
        $ids++;

        return new Uuid(sprintf('0193f000-0000-7000-8000-%012d', $ids));
    };
    $plan = new Uuid('0193f000-0000-7000-8000-100000000000');
    $this->account = PlanAccount::open($plan, $plan, $plan, '2026-001', $this->by, $plan, new Money(10000), ($this->day)('2026-12-24'), $this->by, [
        new InstallmentLine(new Money(4000), ($this->day)('2026-12-24'), PaymentMethod::Cash),
        new InstallmentLine(new Money(3000), ($this->day)('2027-01-24'), PaymentMethod::Pix),
        new InstallmentLine(new Money(3000), ($this->day)('2027-02-24'), PaymentMethod::Pix),
    ], true, $this->newId, $this->clock->now());
    $this->pay = function (int $number, int $cents): void {
        $installment = $this->account->installments()[$number - 1];
        $this->account->recordPayment($installment->id, new Payment(($this->newId)(), new Money($cents), ($this->day)('2026-12-24'), PaymentMethod::Pix, $this->by, $this->clock->now()), ($this->day)('2026-12-24'));
    };
    $this->lines = fn (): array => array_map(static fn (Installment $i): array => [$i->number, $i->line->amount->cents, $i->paid()->cents, $i->status()->value], $this->account->installments());
    $this->failure = static function (callable $call): array {
        try {
            $call();
        } catch (DomainException $error) {
            return [$error->errorCode, array_map(static fn ($v): array => [$v->code, $v->field], $error->violations)];
        }

        return [];
    };
});

test('RN-PLA-033: below what was paid the amendment is refused, unless it was already accepted: then every installment not paid goes down to what it received (T-292)', function (): void {
    ($this->pay)(2, 1000);

    expect(($this->failure)(fn () => $this->account->amend(new Money(4999), null, null, $this->newId)))->toBe(['AMENDMENT_BELOW_PAID', [['AMENDMENT_BELOW_PAID', 'items']]])
        ->and($this->account->total()->cents)->toBe(10000);

    $this->account->amend(new Money(5000), null, null, $this->newId);
    expect(($this->lines)())->toBe([[1, 4000, 4000, 'paid'], [2, 1000, 1000, 'paid'], [3, 0, 0, 'cancelled']]);

    expect(($this->failure)(fn () => $this->account->amend(new Money(10000), null, null, $this->newId)))->toBe(['AMENDMENT_DUE_DATE_REQUIRED', [['AMENDMENT_DUE_DATE_REQUIRED', 'new_installment.due_date']]]);
    $this->account->amend(new Money(10000), ($this->day)('2027-05-10'), PaymentMethod::Boleto, $this->newId);
    expect(($this->lines)()[3])->toBe([4, 5000, 0, 'open'])
        ->and($this->account->installments()[3]->line->method)->toBe(PaymentMethod::Boleto);

    $this->account->amend(new Money(3000), null, null, $this->newId, strict: false);
    expect(($this->lines)())->toBe([[1, 4000, 4000, 'paid'], [2, 1000, 1000, 'paid'], [3, 0, 0, 'cancelled'], [4, 0, 0, 'cancelled']])
        ->and($this->account->total()->cents)->toBe(3000)
        ->and($this->account->openAmount()->cents)->toBe(-2000)
        ->and($this->account->isSettled())->toBeTrue();
});

test('RN-PLA-033: the same value changes nothing; a zero installment keeps its place; the new installment follows the last number', function (): void {
    $this->account->amend(new Money(10000), null, null, $this->newId);
    expect(($this->lines)())->toBe([[1, 4000, 4000, 'paid'], [2, 3000, 0, 'open'], [3, 3000, 0, 'open']]);

    ($this->pay)(2, 3000);
    ($this->pay)(3, 3000);
    $this->account->amend(new Money(10001), ($this->day)('2027-05-10'), null, $this->newId);
    $last = $this->account->installments()[3];
    expect([$last->number, $last->line->amount->cents, $last->line->dueDate->format('Y-m-d'), $last->line->method])->toBe([4, 1, '2027-05-10', PaymentMethod::Pix]);
});

test('RN-PLA-033: an increase is spread over the open installments with the leftover cents on the first; a decrease comes from the last one', function (): void {
    $this->account->amend(new Money(10003), null, null, $this->newId);
    expect(($this->lines)())->toBe([[1, 4000, 4000, 'paid'], [2, 3002, 0, 'open'], [3, 3001, 0, 'open']]);

    $this->account->amend(new Money(6503), null, null, $this->newId);
    expect(($this->lines)())->toBe([[1, 4000, 4000, 'paid'], [2, 2503, 0, 'open'], [3, 0, 0, 'cancelled']])
        ->and($this->account->openAmount()->cents)->toBe(2503);
});

test('RN-PLA-040: the cancellation cancels what is not settled, once, and then no payment, reversal or new due date changes the account', function (): void {
    ($this->pay)(2, 1000);
    $cancelled = $this->account->cancel(new AccountCancellation(($this->day)('2026-12-24'), $this->by, new Money(5000), Money::zero()));

    expect(array_map(static fn (Installment $i): int => $i->number, $cancelled))->toBe([2, 3])
        ->and(($this->lines)())->toBe([[1, 4000, 4000, 'paid'], [2, 3000, 1000, 'cancelled'], [3, 3000, 0, 'cancelled']])
        ->and($this->account->openAmount()->cents)->toBe(0)
        ->and($this->account->isSettled())->toBeFalse()
        ->and($this->account->overdue(($this->day)('2027-12-31')))->toBe([])
        ->and($this->account->cancel(new AccountCancellation(($this->day)('2026-12-25'), $this->by, Money::zero(), Money::zero())))->toBe([])
        ->and($this->account->cancellation()?->cancelledOn->format('Y-m-d'))->toBe('2026-12-24');

    $installment = $this->account->installments()[2]->id;
    $payment = $this->account->installments()[0]->payments[0]->id;
    expect(($this->failure)(fn () => ($this->pay)(3, 100)))->toBe(['ACCOUNT_CANCELLED', []])
        ->and(($this->failure)(fn () => $this->account->reversePayment($payment, new PaymentReversal($this->by, $this->clock->now(), new ReversalReason('Erro.')))))->toBe(['ACCOUNT_CANCELLED', []])
        ->and(($this->failure)(fn () => $this->account->reschedule(0, $installment, ($this->day)('2027-06-01'), PaymentMethod::Pix)))->toBe(['ACCOUNT_CANCELLED', []])
        ->and(($this->failure)(fn () => $this->account->amend(new Money(20000), null, null, $this->newId)))->toBe(['ACCOUNT_CANCELLED', []])
        ->and(fn () => new AccountCancellation(($this->day)('2026-12-24'), $this->by, new Money(-1), Money::zero()))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new AccountCancellation(($this->day)('2026-12-24'), $this->by, Money::zero(), new Money(-1)))->toThrow(InvalidArgumentException::class);
});
