<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * CEP: 8 digits, kept without mask (RN-PAC-005). Accepts "01310-100" and
 * "01.310-100". CEPs start at 01000-000, so 00xxx-xxx is refused.
 */
final readonly class Cep
{
    /** Only the 8 digits. */
    public string $value;

    public function __construct(string $value)
    {
        $digits = str_replace(['.', '-', ' '], '', $value);

        if (preg_match('/^(0[1-9]|[1-9]\d)\d{6}$/', $digits) !== 1) {
            throw DomainException::businessRule('CEP_INVALID', 'CEP inválido.');
        }

        $this->value = $digits;
    }

    /** "01310-100". */
    public function formatted(): string
    {
        return substr($this->value, 0, 5).'-'.substr($this->value, 5);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
