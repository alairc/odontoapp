<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Amount of money in integer cents (RN-GER-004, D-04): never a fractional type.
 * Stored as bigint. Only BRL exists in v1; the currency is part of the API shape
 * ({ "amount": 15000, "currency": "BRL" }, ADR-0002).
 *
 * Every operation stays inside ±PHP_INT_MAX: in PHP an overflowing integer
 * silently turns fractional, which is exactly the D-04 bug.
 *
 * Splitting an amount into parts is not here: where the leftover cents go is
 * a business decision of the module (Q-FIN-01).
 */
final readonly class Money
{
    public const string CURRENCY = 'BRL';

    private const int MAX = PHP_INT_MAX;

    private const int MIN = -PHP_INT_MAX;

    public function __construct(public int $cents)
    {
        if ($cents < self::MIN) {
            throw self::outOfRange();
        }
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function sum(self ...$amounts): self
    {
        $total = self::zero();

        foreach ($amounts as $amount) {
            $total = $total->add($amount);
        }

        return $total;
    }

    public function currency(): string
    {
        return self::CURRENCY;
    }

    public function add(self $other): self
    {
        $b = $other->cents;

        if ($b > 0 ? $this->cents > self::MAX - $b : $this->cents < self::MIN - $b) {
            throw self::outOfRange();
        }

        return new self($this->cents + $b);
    }

    public function subtract(self $other): self
    {
        return $this->add($other->negate());
    }

    public function multiply(int $factor): self
    {
        if ($factor === 0 || $this->cents === 0) {
            return self::zero();
        }

        if ($factor < self::MIN || abs($this->cents) > intdiv(self::MAX, abs($factor))) {
            throw self::outOfRange();
        }

        return new self($this->cents * $factor);
    }

    public function negate(): self
    {
        return new self(-$this->cents);
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    /** -1, 0 or 1. */
    public function compareTo(self $other): int
    {
        return $this->cents <=> $other->cents;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function greaterThan(self $other): bool
    {
        return $this->cents > $other->cents;
    }

    public function lessThan(self $other): bool
    {
        return $this->cents < $other->cents;
    }

    private static function outOfRange(): DomainException
    {
        return DomainException::businessRule('MONEY_OUT_OF_RANGE', 'Valor fora do limite permitido.');
    }
}
