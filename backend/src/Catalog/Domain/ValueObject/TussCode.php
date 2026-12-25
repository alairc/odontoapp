<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The TUSS code of a procedure, optional (RN-CAT-002, D-048): only digits, up
 * to 10, not checked against the official table and not unique.
 */
final readonly class TussCode
{
    public const int MAX_LENGTH = 10;

    public string $value;

    /** @throws DomainException TUSS_CODE_INVALID */
    private function __construct(string $value)
    {
        if (preg_match('/^[0-9]{1,'.self::MAX_LENGTH.'}$/', $value) !== 1) {
            throw DomainException::businessRule('TUSS_CODE_INVALID', 'O código TUSS tem só números, até 10 dígitos.');
        }

        $this->value = $value;
    }

    /**
     * Null when nothing was typed.
     *
     * @throws DomainException TUSS_CODE_INVALID
     */
    public static function fromInput(?string $value): ?self
    {
        $value = trim($value ?? '');

        return $value === '' ? null : new self($value);
    }
}
