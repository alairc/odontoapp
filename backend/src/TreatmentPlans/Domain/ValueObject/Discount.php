<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Money;
use OdontoApp\TreatmentPlans\Domain\Plans\DiscountKind;

/**
 * The discount of a plan (RN-PLA-012, D-087): in reais (cents) or in percent
 * (hundredths: 1050 is 10,5%). The plan keeps the kind and the number; in
 * percent the amount follows the subtotal, rounded to the cent with half a
 * cent up. Never more than the subtotal: a percent goes up to 100%, an amount
 * is checked by the plan.
 */
final readonly class Discount
{
    public const int MAX_PERCENT_HUNDREDTHS = 10_000;

    public const int MAX_AMOUNT_CENTS = UnitPrice::MAX_CENTS * 99 * 100;

    private function __construct(public DiscountKind $kind, public int $value) {}

    /**
     * Null when there is no discount (no kind, or a value of zero).
     *
     * @throws DomainException DISCOUNT_INVALID, under the field "kind" or "value"
     */
    public static function of(?string $kind, ?int $value): ?self
    {
        if ($kind === null && ($value === null || $value === 0)) {
            return null;
        }

        $type = $kind === null ? null : DiscountKind::tryFrom($kind);

        if ($type === null) {
            throw self::invalid('Escolha o desconto em R$ ou em %.', 'kind');
        }

        if ($value === null || $value === 0) {
            return null;
        }

        $max = $type === DiscountKind::Percent ? self::MAX_PERCENT_HUNDREDTHS : self::MAX_AMOUNT_CENTS;

        if ($value < 0 || $value > $max) {
            throw self::invalid($type === DiscountKind::Percent ? 'O desconto vai de 0% a 100%.' : 'Desconto inválido.', 'value');
        }

        return new self($type, $value);
    }

    /** The amount taken from the subtotal. */
    public function amountOf(Money $subtotal): Money
    {
        if ($this->kind === DiscountKind::Amount) {
            return Money::fromCents($this->value);
        }

        return Money::fromCents(intdiv($subtotal->cents * $this->value + 5_000, 10_000));
    }

    private static function invalid(string $message, string $field): DomainException
    {
        return DomainException::businessRule('DISCOUNT_INVALID', $message, new Violation('DISCOUNT_INVALID', $message, $field));
    }
}
