<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Domain\Plans\Face;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanItem;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanStatus;
use OdontoApp\TreatmentPlans\Domain\Plans\PlanTerms;
use OdontoApp\TreatmentPlans\Domain\Plans\TreatmentPlan;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Discount;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanNumber;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanRefund;
use OdontoApp\TreatmentPlans\Domain\ValueObject\PlanText;
use OdontoApp\TreatmentPlans\Domain\ValueObject\Quantity;
use OdontoApp\TreatmentPlans\Domain\ValueObject\ToothSelection;
use OdontoApp\TreatmentPlans\Domain\ValueObject\UnitPrice;

/* The values of a budget (PRD-006 §2), without a database. */

mutates(PlanText::class, PlanNumber::class, Quantity::class, UnitPrice::class, ToothSelection::class, Face::class, Discount::class, PlanItem::class, TreatmentPlan::class, PlanRefund::class);

$id = static fn (int $n): Uuid => new Uuid(sprintf('01936a00-0000-7000-8000-%012d', $n));
$item = static fn (int $cents, int $quantity = 1): PlanItem => new PlanItem($id(90 + $quantity), $id(2), PlanText::description('Restauração'), new UnitPrice($cents), new Quantity($quantity), ToothSelection::none());
$terms = static fn (?Discount $discount = null, string $date = '2026-12-24', int $days = 30): PlanTerms => new PlanTerms($id(3), $id(4), new DateTimeImmutable($date), null, $days, $discount);
$code = static function (callable $make): string {
    try {
        $make();
    } catch (DomainException $error) {
        return $error->errorCode.' '.implode(',', array_map(static fn ($v): string => (string) $v->field, $error->violations));
    }

    return 'ok';
};

test('RN-PLA-006: the number reads AAAA-NNN and grows past 999', function (): void {
    expect((string) new PlanNumber(2027, 1))->toBe('2027-001')
        ->and((string) new PlanNumber(2027, 999))->toBe('2027-999')
        ->and((string) new PlanNumber(2027, 1000))->toBe('2027-1000')
        ->and(static fn () => new PlanNumber(2027, 0))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => new PlanNumber(1999, 1))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => new PlanNumber(10000, 1))->toThrow(InvalidArgumentException::class);
    expect((string) new PlanNumber(2000, 1))->toBe('2000-001')->and((string) new PlanNumber(9999, 1))->toBe('9999-001');
});

test('RN-PLA-011: quantity from 1 to 99 and unit price from R$ 0,00 to R$ 9.999.999,99', function () use ($code): void {
    expect((new Quantity(1))->value)->toBe(1)->and((new Quantity(99))->value)->toBe(99)
        ->and($code(static fn () => new Quantity(0)))->toBe('PLAN_ITEM_QUANTITY_INVALID ')
        ->and($code(static fn () => new Quantity(100)))->toBe('PLAN_ITEM_QUANTITY_INVALID ')
        ->and((new UnitPrice(0))->amount->cents)->toBe(0)
        ->and((new UnitPrice(999_999_999))->amount->cents)->toBe(999_999_999)
        ->and($code(static fn () => new UnitPrice(-1)))->toBe('PLAN_ITEM_PRICE_INVALID ')
        ->and($code(static fn () => new UnitPrice(1_000_000_000)))->toBe('PLAN_ITEM_PRICE_INVALID ');
});

test('RN-PLA-004: the texts of a plan are normalized and limited', function () use ($code): void {
    expect(PlanText::description("  Resina \n no\t16  ")->value)->toBe('Resina no 16')
        ->and(PlanText::description(str_repeat('a', 200))->value)->toHaveLength(200)
        ->and($code(static fn () => PlanText::description(str_repeat('a', 201))))->toBe('TEXT_TOO_LONG ')
        ->and($code(static fn () => PlanText::description(" \n ")))->toBe('TEXT_REQUIRED ')
        ->and(PlanText::notes(" Linha  1 \r\n\r\n  Linha 2\r ")?->value)->toBe("Linha 1\n\nLinha 2")
        ->and(PlanText::notes("a\rb\r\nc")?->value)->toBe("a\nb\nc")
        ->and(PlanText::notes(" \n "))->toBeNull()
        ->and(PlanText::notes(null))->toBeNull()
        ->and(PlanText::notes(str_repeat('a', 1000))?->value)->toHaveLength(1000)
        ->and($code(static fn () => PlanText::notes(str_repeat('a', 1001))))->toBe('TEXT_TOO_LONG ')
        ->and(PlanText::reason(str_repeat('a', 500))?->value)->toHaveLength(500)
        ->and($code(static fn () => PlanText::reason(str_repeat('a', 501))))->toBe('TEXT_TOO_LONG ')
        ->and(PlanText::description("Cafe\u{0301}")->value)->toBe("Caf\u{00e9}")
        ->and($code(static fn () => PlanText::description("\xff")))->toBe('TEXT_INVALID ');
});

test('RN-PLA-013: FDI teeth, permanent and deciduous; faces with I read as O and P as L; a region instead of teeth', function () use ($code): void {
    $valid = array_values(array_filter(range(-20, 120), ToothSelection::isTooth(...)));
    expect($valid)->toBe([...range(11, 18), ...range(21, 28), ...range(31, 38), ...range(41, 48), ...range(51, 55), ...range(61, 65), ...range(71, 75), ...range(81, 85)]);

    $place = ToothSelection::of([48, 11, 48], null, ['l', 'P', 'i', 'D', 'M', 'V', 'O']);
    expect($place->teeth)->toBe([11, 48])
        ->and($place->faceCodes())->toBe(['M', 'D', 'O', 'V', 'L'])
        ->and($place->region)->toBeNull()
        ->and($place->isNone())->toBeFalse()
        ->and(ToothSelection::of([], 'sextant_3', [])->region?->value)->toBe('sextant_3')
        ->and(ToothSelection::of([], 'sextant_3', [])->isNone())->toBeFalse()
        ->and(ToothSelection::of([], null, [])->isNone())->toBeTrue()
        ->and(ToothSelection::none()->faceCodes())->toBe([])
        ->and($code(static fn () => ToothSelection::of([10], null, [])))->toBe('TOOTH_INVALID teeth')
        ->and($code(static fn () => ToothSelection::of([10, 59], null, [])))->toBe('TOOTH_INVALID teeth')
        ->and($code(static fn () => ToothSelection::of([11], 'upper_arch', ['X', 'Y'])))->toBe('TOOTH_INVALID region,faces')
        ->and($code(static fn () => ToothSelection::of([], 'mouth', [])))->toBe('TOOTH_INVALID region')
        ->and($code(static fn () => ToothSelection::of([], 'lower_arch', ['M'])))->toBe('TOOTH_INVALID faces')
        ->and($code(static fn () => ToothSelection::of([11], null, [1, 'X'])))->toBe('TOOTH_INVALID faces')
        ->and(Face::fromInput(' m '))->toBe(Face::Mesial);
});

test('RN-PLA-012: a discount in reais or in percent, rounded half a cent up, never more than 100%', function () use ($code): void {
    expect(Discount::of(null, null))->toBeNull()
        ->and(Discount::of(null, 0))->toBeNull()
        ->and(Discount::of('amount', 0))->toBeNull()
        ->and(Discount::of('percent', null))->toBeNull()
        ->and(Discount::of('amount', 5000)?->amountOf(Money::fromCents(1))->cents)->toBe(5000)
        ->and(Discount::of('percent', 1050)?->amountOf(Money::fromCents(3333))->cents)->toBe(350)
        ->and(Discount::of('percent', 1500)?->amountOf(Money::fromCents(3333))->cents)->toBe(500)
        ->and(Discount::of('percent', 1)?->amountOf(Money::fromCents(4999))->cents)->toBe(0)
        ->and(Discount::of('percent', 1)?->amountOf(Money::fromCents(5000))->cents)->toBe(1)
        ->and(Discount::of('percent', 10000)?->amountOf(Money::fromCents(3333))->cents)->toBe(3333)
        ->and($code(static fn () => Discount::of('percent', 10001)))->toBe('DISCOUNT_INVALID value')
        ->and($code(static fn () => Discount::of('percent', -1)))->toBe('DISCOUNT_INVALID value')
        ->and($code(static fn () => Discount::of('amount', -1)))->toBe('DISCOUNT_INVALID value')
        ->and($code(static fn () => Discount::of('amount', Discount::MAX_AMOUNT_CENTS + 1)))->toBe('DISCOUNT_INVALID value')
        ->and(Discount::of('amount', Discount::MAX_AMOUNT_CENTS)?->value)->toBe(Discount::MAX_AMOUNT_CENTS)
        ->and($code(static fn () => Discount::of(null, 10)))->toBe('DISCOUNT_INVALID kind')
        ->and($code(static fn () => Discount::of('gift', 10)))->toBe('DISCOUNT_INVALID kind');
});

test('CA-PLA-001: the value is the sum of the items less the discount; a draft changes, is refused or discarded once (RN-PLA-020, RN-PLA-024)', function () use ($id, $item, $terms, $code): void {
    $plan = TreatmentPlan::draft($id(1), $id(5), $id(6), new PlanNumber(2026, 1), $terms(Discount::of('amount', 5000)), [$item(15000, 2), $item(10000)], $id(3), new DateTimeImmutable('2026-12-24 09:00'));

    expect($plan->subtotal()->cents)->toBe(40000)
        ->and($plan->discountAmount()->cents)->toBe(5000)
        ->and($plan->total()->cents)->toBe(35000)
        ->and($plan->validUntil()->format('Y-m-d'))->toBe('2027-01-23')
        ->and($plan->isDraft())->toBeTrue()
        ->and($plan->isResponsible($id(3)))->toBeTrue()
        ->and($plan->isResponsible($id(7)))->toBeFalse()
        ->and($plan->status())->toBe(PlanStatus::Draft);

    expect($code(static fn () => TreatmentPlan::draft($id(1), $id(5), $id(6), new PlanNumber(2026, 1), $terms(Discount::of('amount', 1001)), [$item(1000)], $id(3), new DateTimeImmutable)))->toBe('DISCOUNT_EXCEEDS_SUBTOTAL discount.value')
        ->and($code(static fn () => TreatmentPlan::check($terms(Discount::of('amount', 1000)), [$item(1000)])))->toBe('ok')
        ->and($code(static fn () => TreatmentPlan::check($terms(), array_fill(0, 101, $item(1)))))->toBe('PLAN_ITEMS_LIMIT items')
        ->and($code(static fn () => TreatmentPlan::check($terms(), array_fill(0, 100, $item(1)))))->toBe('ok');

    $none = TreatmentPlan::draft($id(1), $id(5), $id(6), new PlanNumber(2026, 1), $terms(), [], $id(3), new DateTimeImmutable);
    expect($none->total()->cents)->toBe(0)->and($none->discountAmount()->cents)->toBe(0);

    $plan->markPersisted();
    expect($code(static fn () => $plan->change(0, $terms(), [], $id(7), new DateTimeImmutable)))->toBe('VERSION_CONFLICT ')
        ->and($code(static fn () => $plan->change(1, $terms(Discount::of('amount', 101)), [$item(100)], $id(7), new DateTimeImmutable)))->toBe('DISCOUNT_EXCEEDS_SUBTOTAL discount.value');
    $plan->change(1, $terms(), [$item(100)], $id(7), new DateTimeImmutable('2026-12-24 10:00'));
    expect($plan->total()->cents)->toBe(100)->and($plan->updatedBy())->toEqual($id(7));
    $plan->markPersisted();

    $plan->refuse(2, PlanText::reason('Caro'), $id(8), new DateTimeImmutable('2026-12-24 11:00'));
    expect($plan->status())->toBe(PlanStatus::Refused)
        ->and($plan->refusalReason()?->value)->toBe('Caro')
        ->and($plan->closedBy())->toEqual($id(8))
        ->and($plan->closedAt()?->format('H:i'))->toBe('11:00')
        ->and($plan->updatedBy())->toEqual($id(8))
        ->and($code(static fn () => $plan->discard(2, $id(8), new DateTimeImmutable)))->toBe('PLAN_NOT_DRAFT ')
        ->and($code(static fn () => $plan->change(2, $terms(), [], $id(8), new DateTimeImmutable)))->toBe('PLAN_NOT_DRAFT ')
        ->and($code(static fn () => $plan->refuse(1, null, $id(8), new DateTimeImmutable)))->toBe('VERSION_CONFLICT ');

    $discarded = TreatmentPlan::draft($id(1), $id(5), $id(6), new PlanNumber(2026, 2), $terms(), [], $id(3), new DateTimeImmutable);
    $discarded->discard(0, $id(9), new DateTimeImmutable('2026-12-24 12:00'));
    expect($discarded->status())->toBe(PlanStatus::Discarded)->and($discarded->closedBy())->toEqual($id(9))->and($discarded->isDraft())->toBeFalse();
});

test('RN-PLA-012: the discount message says what is wrong', function (): void {
    $message = static function (callable $make): string {
        try {
            $make();
        } catch (DomainException $error) {
            return $error->violations[0]->message;
        }

        return '';
    };

    expect($message(static fn () => Discount::of('percent', 10001)))->toBe('O desconto vai de 0% a 100%.')
        ->and($message(static fn () => Discount::of('amount', -1)))->toBe('Desconto inválido.')
        ->and($message(static fn () => Discount::of('gift', 1)))->toBe('Escolha o desconto em R$ ou em %.');
});

test('RN-PLA-041: a refund has its day and method and only a refund has them; a retention has its reason; neither is negative', function (): void {
    $day = new DateTimeImmutable('2026-12-24');
    $reason = PlanText::reason('Material já usado.');
    $refund = new PlanRefund(new Money(5000), $day, 'pix', new Money(2000), $reason);

    expect($refund->paid()->cents)->toBe(7000)
        ->and((new PlanRefund(Money::zero(), null, null, Money::zero(), null))->paid()->cents)->toBe(0)
        ->and(fn () => new PlanRefund(new Money(-1), null, null, new Money(1), $reason))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PlanRefund(new Money(1), $day, 'pix', new Money(-1), null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PlanRefund(new Money(1), $day, null, Money::zero(), null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PlanRefund(new Money(1), null, 'pix', Money::zero(), null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PlanRefund(Money::zero(), $day, null, Money::zero(), null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PlanRefund(Money::zero(), null, 'pix', Money::zero(), null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PlanRefund(Money::zero(), null, null, new Money(1), null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new PlanRefund(Money::zero(), null, null, Money::zero(), $reason))->toThrow(InvalidArgumentException::class);
});
