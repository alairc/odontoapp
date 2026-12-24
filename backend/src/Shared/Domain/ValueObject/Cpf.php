<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * CPF: 11 digits with two check digits (modulo 11). Accepts the usual mask
 * ("111.444.777-35") and keeps only the digits. A sequence of one repeated
 * digit passes the arithmetic but is not a CPF, so it is refused.
 */
final readonly class Cpf
{
    /** Only the 11 digits. */
    public string $value;

    public function __construct(string $value)
    {
        $digits = str_replace(['.', '-', ' '], '', $value);

        if (preg_match('/^\d{11}$/', $digits) !== 1 || preg_match('/^(\d)\1{10}$/', $digits) === 1) {
            throw self::invalid();
        }

        $base = substr($digits, 0, 9);
        $first = self::checkDigit($base);
        $second = self::checkDigit($base.$first);

        if ($digits !== "{$base}{$first}{$second}") {
            throw self::invalid();
        }

        $this->value = $digits;
    }

    /** "111.444.777-35". */
    public function formatted(): string
    {
        return sprintf('%s.%s.%s-%s', substr($this->value, 0, 3), substr($this->value, 3, 3), substr($this->value, 6, 3), substr($this->value, 9));
    }

    /** "***.444.777-**": the middle digits only, for lists and events (RN-PAC-021, PRD-002 §3). */
    public function masked(): string
    {
        return sprintf('***.%s.%s-**', substr($this->value, 3, 3), substr($this->value, 6, 3));
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * Weights go 2, 3, ... from the rightmost digit; a remainder of 10 counts as 0.
     */
    private static function checkDigit(string $digits): int
    {
        $sum = 0;
        $last = strlen($digits) - 1;

        for ($i = $last; $i >= 0; $i--) {
            $sum += (ord($digits[$i]) - 48) * (2 + $last - $i);
        }

        return ($sum * 10) % 11 % 10;
    }

    private static function invalid(): DomainException
    {
        return DomainException::businessRule('CPF_INVALID', 'CPF inválido.');
    }
}
