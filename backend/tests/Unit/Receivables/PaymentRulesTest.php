<?php

declare(strict_types=1);

use OdontoApp\Receivables\Domain\Accounts\Installment;
use OdontoApp\Receivables\Domain\Accounts\InstallmentStatus;
use OdontoApp\Receivables\Domain\Accounts\Payment;
use OdontoApp\Receivables\Domain\Accounts\PaymentMethod;
use OdontoApp\Receivables\Domain\Accounts\PlanAccount;
use OdontoApp\Receivables\Domain\ValueObject\InstallmentLine;
use OdontoApp\Receivables\Domain\ValueObject\PaymentReversal;
use OdontoApp\Receivables\Domain\ValueObject\ReversalReason;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\FrozenClock;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/* The payment rules of the financial module (PRD-006 §3.2 and §3.3), without the database. */

mutates(PlanAccount::class, Installment::class, Payment::class, ReversalReason::class);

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
        new InstallmentLine(new Money(6000), ($this->day)('2027-01-24'), PaymentMethod::Pix),
    ], true, $this->newId, $this->clock->now());
    $this->payment = fn (int $cents, string $on = '2026-12-24'): Payment => new Payment(($this->newId)(), new Money($cents), ($this->day)($on), PaymentMethod::Pix, $this->by, $this->clock->now());
    $this->reversal = fn (string $reason = 'Cheque devolvido.'): PaymentReversal => new PaymentReversal($this->by, $this->clock->now(), new ReversalReason($reason));
    $this->failure = static function (callable $call): array {
        try {
            $call();
        } catch (DomainException $error) {
            return [$error->errorCode, array_map(static fn ($v): array => [$v->code, $v->field], $error->violations)];
        }

        return [];
    };
});

test('RN-FIN-021: the open amount is the value less the payments not reversed, and the plan is settled at zero', function (): void {
    $account = $this->account;
    $second = $account->installments()[1]->id;

    expect($account->openAmount()->cents)->toBe(6000)
        ->and($account->isSettled())->toBeFalse();

    $account->recordPayment($second, ($this->payment)(6000), ($this->day)('2026-12-24'));
    expect($account->openAmount()->cents)->toBe(0)
        ->and($account->isSettled())->toBeTrue()
        ->and($account->installments()[1]->status())->toBe(InstallmentStatus::Paid);

    $account->reversePayment($account->installments()[0]->payments[0]->id, ($this->reversal)());
    expect($account->paid()->cents)->toBe(6000)
        ->and($account->openAmount()->cents)->toBe(4000)
        ->and($account->isSettled())->toBeFalse()
        ->and($account->installments()[0]->status())->toBe(InstallmentStatus::Open)
        ->and($account->installments()[0]->payments)->toHaveCount(1);
});

test('RN-FIN-013: payments up to the balance; the rules are checked together, at the payment\'s own fields', function (): void {
    $account = $this->account;
    $second = $account->installments()[1]->id;
    $today = ($this->day)('2026-12-24');

    expect(($this->failure)(fn () => $account->recordPayment($second, ($this->payment)(6001, '2026-12-25'), $today)))
        ->toBe(['VALIDATION_FAILED', [['PAYMENT_EXCEEDS_BALANCE', 'amount_cents'], ['PAYMENT_DATE_IN_FUTURE', 'paid_on']]])
        ->and(($this->failure)(fn () => $account->recordPayment($second, ($this->payment)(0, '2026-12-23'), $today)))
        ->toBe(['VALIDATION_FAILED', [['PAYMENT_AMOUNT_INVALID', 'amount_cents'], ['PAYMENT_DATE_BEFORE_APPROVAL', 'paid_on']]])
        ->and(($this->failure)(fn () => $account->recordPayment(($this->newId)(), ($this->payment)(100), $today)))
        ->toBe(['INSTALLMENT_NOT_FOUND', []]);

    $installment = $account->recordPayment($second, ($this->payment)(2500), $today);
    expect($installment->status())->toBe(InstallmentStatus::PartiallyPaid)
        ->and($installment->balance()->cents)->toBe(3500)
        ->and($account->installments()[1])->toEqual($installment)
        ->and($account->installments()[0]->payments)->toHaveCount(1);
});

test('RN-FIN-014: a reversal marks the whole payment once; an unknown payment is not found', function (): void {
    $account = $this->account;
    $payment = $account->installments()[0]->payments[0];

    [$installment, $reversed] = $account->reversePayment($payment->id, ($this->reversal)());
    expect($reversed->isReversed())->toBeTrue()
        ->and($reversed->amount)->toEqual($payment->amount)
        ->and($installment->payments[0])->toEqual($reversed)
        ->and($payment->isReversed())->toBeFalse()
        ->and(($this->failure)(fn () => $account->reversePayment($payment->id, ($this->reversal)())))->toBe(['PAYMENT_ALREADY_REVERSED', []])
        ->and(($this->failure)(fn () => $account->reversePayment(($this->newId)(), ($this->reversal)())))->toBe(['PAYMENT_NOT_FOUND', []]);

    $later = $account->installments()[1];
    $account->recordPayment($later->id, ($this->payment)(1000), ($this->day)('2026-12-24'));
    [$second] = $account->reversePayment($account->installments()[1]->payments[0]->id, ($this->reversal)());
    expect($second->number)->toBe(2)
        ->and($second->paid()->cents)->toBe(0);
});

test('RN-FIN-014: the reason is required, normalized and up to 500 characters', function (): void {
    expect((new ReversalReason("  Cheque\t  devolvido \r\n\r\n pelo   banco. "))->value)->toBe("Cheque devolvido\n\npelo banco.")
        ->and((new ReversalReason(str_repeat('é', 500)))->value)->toBe(str_repeat('é', 500))
        ->and(($this->failure)(fn () => new ReversalReason(" \n ")))->toBe(['REVERSAL_REASON_REQUIRED', []])
        ->and(($this->failure)(fn () => new ReversalReason(str_repeat('a', 501))))->toBe(['TEXT_TOO_LONG', []])
        ->and((new ReversalReason("e\u{0301}"))->value)->toBe("\u{00e9}")
        ->and((new ReversalReason("Primeira\rsegunda"))->value)->toBe("Primeira\nsegunda")
        ->and(($this->failure)(fn () => new ReversalReason("\xff")))->toBe(['REVERSAL_REASON_REQUIRED', []]);

    try {
        new ReversalReason(str_repeat('a', 501));
    } catch (DomainException $error) {
        expect($error->getMessage())->toBe('Use no máximo 500 caracteres.');
    }
});

test('RN-FIN-007: only an installment not fully paid changes due date and method, with the version; the value stays', function (): void {
    $account = $this->account;
    [$first, $second] = $account->installments();

    $changed = $account->reschedule(0, $second->id, ($this->day)('2027-02-10'), PaymentMethod::Boleto);
    expect($changed->line)->toEqual(new InstallmentLine(new Money(6000), ($this->day)('2027-02-10'), PaymentMethod::Boleto))
        ->and($account->installments()[1])->toEqual($changed)
        ->and(($this->failure)(fn () => $account->reschedule(0, $first->id, ($this->day)('2027-02-10'), PaymentMethod::Boleto)))->toBe(['INSTALLMENT_ALREADY_PAID', []])
        ->and(($this->failure)(fn () => $account->reschedule(1, $second->id, ($this->day)('2027-02-10'), PaymentMethod::Boleto)))->toBe(['VERSION_CONFLICT', []]);

    $account->recordPayment($second->id, ($this->payment)(100), ($this->day)('2026-12-24'));
    expect($account->reschedule(0, $second->id, ($this->day)('2027-03-01'), PaymentMethod::Cash)->line->method)->toBe(PaymentMethod::Cash);
});

test('RN-FIN-012: the invoice mark changes on any installment, paid or not', function (): void {
    $account = $this->account;
    [$first, $second] = $account->installments();

    expect($account->markInvoice($first->id, true)->invoiceIssued)->toBeTrue()
        ->and($account->installments()[0]->invoiceIssued)->toBeTrue()
        ->and($account->installments()[1]->invoiceIssued)->toBeFalse()
        ->and($account->markInvoice($first->id, false)->invoiceIssued)->toBeFalse()
        ->and($account->markInvoice($second->id, true)->payments)->toBe([]);
});

test('RN-FIN-020: the overdue installments are the ones with balance due before today', function (): void {
    $account = $this->account;

    expect($account->overdue(($this->day)('2027-01-24')))->toBe([])
        ->and(array_map(static fn (Installment $i): int => $i->number, $account->overdue(($this->day)('2027-01-25'))))->toBe([2]);

    $account->reversePayment($account->installments()[0]->payments[0]->id, ($this->reversal)());
    expect(array_map(static fn (Installment $i): int => $i->number, $account->overdue(($this->day)('2027-01-25'))))->toBe([1, 2]);
});
