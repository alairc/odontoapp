<?php

declare(strict_types=1);

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Money;

mutates(Money::class);

function outOfRange(Closure $operation): void
{
    expect($operation)->toThrow(DomainException::class, 'Valor fora do limite permitido.');
}

test('D-04: money is integer cents in BRL', function (): void {
    $money = Money::fromCents(123456);

    expect($money->cents)->toBe(123456)
        ->and($money->currency())->toBe('BRL')
        ->and(Money::CURRENCY)->toBe('BRL')
        ->and(Money::zero()->cents)->toBe(0)
        ->and((new Money(-150))->cents)->toBe(-150);
});

test('D-04: adding and subtracting cents is exact (0,10 + 0,20 = 0,30)', function (int $a, int $b, int $sum, int $difference): void {
    expect(Money::fromCents($a)->add(Money::fromCents($b))->cents)->toBe($sum)
        ->and(Money::fromCents($a)->subtract(Money::fromCents($b))->cents)->toBe($difference);
})->with([
    '0,10 and 0,20' => [10, 20, 30, -10],
    '999,99 and 0,01' => [99999, 1, 100000, 99998],
    'negative' => [-500, 200, -300, -700],
    'zero' => [0, 0, 0, 0],
]);

test('D-04: a sum of many amounts is exact', function (): void {
    expect(Money::sum(Money::fromCents(3333), Money::fromCents(3333), Money::fromCents(3334))->cents)->toBe(10000)
        ->and(Money::sum()->cents)->toBe(0)
        ->and(Money::sum(...array_fill(0, 12, Money::fromCents(8333)))->cents)->toBe(99996);
});

test('D-04: multiplying by a quantity is exact', function (int $cents, int $factor, int $result): void {
    expect(Money::fromCents($cents)->multiply($factor)->cents)->toBe($result);
})->with([
    'three units' => [15000, 3, 45000],
    'by one' => [15000, 1, 15000],
    'by zero' => [15000, 0, 0],
    'zero amount by a huge factor' => [0, PHP_INT_MAX, 0],
    'zero amount by the smallest int' => [0, PHP_INT_MIN, 0],
    'negative factor' => [15000, -2, -30000],
    'negative amount' => [-15000, 2, -30000],
    'at the limit' => [intdiv(PHP_INT_MAX, 2), 2, intdiv(PHP_INT_MAX, 2) * 2],
    'at the limit, negative' => [-intdiv(PHP_INT_MAX, 2), 2, -intdiv(PHP_INT_MAX, 2) * 2],
    'one cent by the most negative factor' => [1, -PHP_INT_MAX, -PHP_INT_MAX],
    'minus one cent by the most negative factor' => [-1, -PHP_INT_MAX, PHP_INT_MAX],
]);

test('D-04: no operation silently overflows into a fractional number', function (Closure $operation): void {
    outOfRange($operation);
})->with([
    'add past the maximum' => [fn () => Money::fromCents(PHP_INT_MAX)->add(Money::fromCents(1))],
    'add past the minimum' => [fn () => Money::fromCents(-PHP_INT_MAX)->add(Money::fromCents(-1))],
    'add past the minimum by more than one cent' => [fn () => Money::fromCents(-PHP_INT_MAX + 5)->add(Money::fromCents(-10))],
    'add past the maximum by more than one cent' => [fn () => Money::fromCents(PHP_INT_MAX - 5)->add(Money::fromCents(10))],
    'subtract past the minimum' => [fn () => Money::fromCents(-PHP_INT_MAX)->subtract(Money::fromCents(1))],
    'subtract past the maximum' => [fn () => Money::fromCents(PHP_INT_MAX)->subtract(Money::fromCents(-1))],
    'multiply past the maximum' => [fn () => Money::fromCents(intdiv(PHP_INT_MAX, 2) + 1)->multiply(2)],
    'multiply past the minimum' => [fn () => Money::fromCents(intdiv(PHP_INT_MAX, 2) + 1)->multiply(-2)],
    'multiply a negative past the limit' => [fn () => Money::fromCents(-intdiv(PHP_INT_MAX, 2) - 1)->multiply(2)],
    'multiply by the smallest int' => [fn () => Money::fromCents(1)->multiply(PHP_INT_MIN)],
    'the smallest int itself' => [fn () => new Money(PHP_INT_MIN)],
]);

test('D-04: the extremes of the range are valid amounts', function (): void {
    expect(Money::fromCents(PHP_INT_MAX - 1)->add(Money::fromCents(1))->cents)->toBe(PHP_INT_MAX)
        ->and(Money::fromCents(-PHP_INT_MAX + 1)->add(Money::fromCents(-1))->cents)->toBe(-PHP_INT_MAX)
        ->and(Money::fromCents(PHP_INT_MAX)->add(Money::fromCents(-PHP_INT_MAX))->cents)->toBe(0)
        ->and(Money::fromCents(PHP_INT_MAX)->negate()->cents)->toBe(-PHP_INT_MAX)
        ->and(Money::fromCents(PHP_INT_MAX)->add(Money::zero())->cents)->toBe(PHP_INT_MAX)
        ->and(Money::fromCents(-PHP_INT_MAX)->add(Money::zero())->cents)->toBe(-PHP_INT_MAX);
});

test('D-04: sign and comparison', function (int $a, int $b, int $compare): void {
    $x = Money::fromCents($a);
    $y = Money::fromCents($b);

    expect($x->compareTo($y))->toBe($compare)
        ->and($x->equals($y))->toBe($compare === 0)
        ->and($x->greaterThan($y))->toBe($compare === 1)
        ->and($x->lessThan($y))->toBe($compare === -1);
})->with([
    'less' => [99, 100, -1],
    'equal' => [100, 100, 0],
    'greater' => [101, 100, 1],
    'negative less' => [-1, 0, -1],
]);

test('D-04: zero, positive and negative', function (int $cents, bool $zero, bool $positive, bool $negative): void {
    $money = Money::fromCents($cents);

    expect($money->isZero())->toBe($zero)
        ->and($money->isPositive())->toBe($positive)
        ->and($money->isNegative())->toBe($negative)
        ->and($money->negate()->cents)->toBe(-$cents);
})->with([
    'zero' => [0, true, false, false],
    'one cent' => [1, false, true, false],
    'minus one cent' => [-1, false, false, true],
]);

test('D-04: amounts are immutable: operations return a new amount', function (): void {
    $price = Money::fromCents(1000);
    $price->add(Money::fromCents(1));
    $price->multiply(3);
    $price->negate();

    expect($price->cents)->toBe(1000);
});
