<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * CNPJ: 14 characters, the last two are check digits (modulo 11).
 *
 * Since July 2026 the Receita Federal also issues alphanumeric CNPJs: the first
 * 12 characters may be A-Z or 0-9, the check digits stay numeric. Each character
 * is worth its ASCII code minus 48 (so digits keep their value and A = 17), which
 * makes the old numeric CNPJ a special case of the same algorithm.
 *
 * Accepts the usual mask ("12.ABC.345/01DE-35"), letters in any case, and keeps
 * the 14 characters in upper case.
 */
final readonly class Cnpj
{
    /** The 14 characters, upper case, without mask. */
    public string $value;

    public function __construct(string $value)
    {
        $characters = str_replace(['.', '/', '-', ' '], '', strtoupper($value));

        if (preg_match('/^[0-9A-Z]{12}[0-9]{2}$/', $characters) !== 1 || preg_match('/^(.)\1{13}$/', $characters) === 1) {
            throw self::invalid();
        }

        $base = substr($characters, 0, 12);
        $first = self::checkDigit($base);
        $second = self::checkDigit($base.$first);

        if ($characters !== "{$base}{$first}{$second}") {
            throw self::invalid();
        }

        $this->value = $characters;
    }

    /** "12.ABC.345/01DE-35". */
    public function formatted(): string
    {
        return sprintf('%s.%s.%s/%s-%s', substr($this->value, 0, 2), substr($this->value, 2, 3), substr($this->value, 5, 3), substr($this->value, 8, 4), substr($this->value, 12));
    }

    public function isAlphanumeric(): bool
    {
        return preg_match('/[A-Z]/', $this->value) === 1;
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
     * Weights go 2, 3, ..., 9 from the rightmost character, then start again at 2.
     */
    private static function checkDigit(string $characters): int
    {
        $sum = 0;
        $last = strlen($characters) - 1;

        for ($i = $last; $i >= 0; $i--) {
            $sum += (ord($characters[$i]) - 48) * (2 + ($last - $i) % 8);
        }

        $remainder = $sum % 11;

        return $remainder < 2 ? 0 : 11 - $remainder;
    }

    private static function invalid(): DomainException
    {
        return DomainException::businessRule('CNPJ_INVALID', 'CNPJ inválido.');
    }
}
