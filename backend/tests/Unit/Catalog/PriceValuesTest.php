<?php

declare(strict_types=1);

use OdontoApp\Catalog\Domain\ValueObject\AdjustmentPercent;
use OdontoApp\Catalog\Domain\ValueObject\Price;
use OdontoApp\Shared\Domain\Error\DomainException;

/* Prices and adjustment percentages (RN-CAT-004, RN-CAT-018, CA-CAT-005). */

mutates(Price::class, AdjustmentPercent::class);

$code = static function (callable $make): string {
    try {
        $make();
    } catch (DomainException $error) {
        return $error->errorCode;
    }

    return 'none';
};

test('RN-CAT-004: a price goes from 0 to 999.999.999 cents, as Money', function () use ($code): void {
    expect((new Price(0))->cents())->toBe(0)
        ->and((new Price(999_999_999))->amount->cents)->toBe(999_999_999)
        ->and($code(static fn () => new Price(-1)))->toBe('PRICE_INVALID')
        ->and($code(static fn () => new Price(1_000_000_000)))->toBe('PRICE_INVALID');
});

test('RN-CAT-018: the percentage is read with dot or comma, up to two decimals, from −50 to +100', function () use ($code): void {
    expect(AdjustmentPercent::fromInput('10')->hundredths)->toBe(1000)
        ->and(AdjustmentPercent::fromInput(' +7,25 ')->hundredths)->toBe(725)
        ->and(AdjustmentPercent::fromInput('-12.5')->hundredths)->toBe(-1250)
        ->and(AdjustmentPercent::fromInput('0.05')->hundredths)->toBe(5)
        ->and(AdjustmentPercent::fromInput('-50')->hundredths)->toBe(-5000)
        ->and(AdjustmentPercent::fromInput('100.00')->hundredths)->toBe(10000)
        ->and(AdjustmentPercent::fromInput('-0')->hundredths)->toBe(0)
        ->and($code(static fn () => AdjustmentPercent::fromInput('100.01')))->toBe('ADJUSTMENT_PERCENT_INVALID')
        ->and($code(static fn () => AdjustmentPercent::fromInput('-50.01')))->toBe('ADJUSTMENT_PERCENT_INVALID')
        ->and($code(static fn () => AdjustmentPercent::fromInput('1.234')))->toBe('ADJUSTMENT_PERCENT_INVALID')
        ->and($code(static fn () => AdjustmentPercent::fromInput('1000')))->toBe('ADJUSTMENT_PERCENT_INVALID')
        ->and($code(static fn () => AdjustmentPercent::fromInput('.5')))->toBe('ADJUSTMENT_PERCENT_INVALID')
        ->and($code(static fn () => AdjustmentPercent::fromInput('10%')))->toBe('ADJUSTMENT_PERCENT_INVALID')
        ->and($code(static fn () => AdjustmentPercent::fromInput(null)))->toBe('ADJUSTMENT_PERCENT_INVALID');
});

test('CA-CAT-005: applied, the result is rounded to the cent, half a cent up', function (): void {
    $apply = static fn (string $percent, int $cents): int => AdjustmentPercent::fromInput($percent)->apply(new Price($cents))->cents();

    expect($apply('10', 3335))->toBe(3669)
        ->and($apply('10', 3334))->toBe(3667)
        ->and($apply('-12.5', 3335))->toBe(2918)
        ->and($apply('-50', 3))->toBe(2)
        ->and($apply('-50', 1))->toBe(1)
        ->and($apply('0.01', 5000))->toBe(5001)
        ->and($apply('0.01', 4999))->toBe(4999)
        ->and($apply('0.01', 15000))->toBe(15002)
        ->and($apply('100', 999))->toBe(1998)
        ->and($apply('0', 0))->toBe(0);
});

test('RN-CAT-018: the percentage is shown with two decimals and its sign', function (): void {
    expect(AdjustmentPercent::fromInput('10')->value())->toBe('10.00')
        ->and(AdjustmentPercent::fromInput('-12,5')->value())->toBe('-12.50')
        ->and(AdjustmentPercent::fromInput('-0.05')->value())->toBe('-0.05')
        ->and(AdjustmentPercent::fromInput('7.25')->value())->toBe('7.25')
        ->and(AdjustmentPercent::fromInput('0')->value())->toBe('0.00');
});
