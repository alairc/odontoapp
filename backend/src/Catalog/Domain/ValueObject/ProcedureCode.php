<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\ValueObject;

use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The clinic's own code of a procedure, optional (RN-CAT-002): up to 20
 * characters on one line, spaces collapsed. Two procedures of a clinic may not
 * share it, case ignored.
 */
final readonly class ProcedureCode
{
    public const int MAX_LENGTH = 20;

    public string $value;

    /** @throws DomainException PROCEDURE_CODE_TOO_LONG */
    private function __construct(string $value)
    {
        if (mb_strlen($value) > self::MAX_LENGTH) {
            throw DomainException::businessRule('PROCEDURE_CODE_TOO_LONG', 'O código pode ter no máximo 20 caracteres.');
        }

        $this->value = $value;
    }

    /**
     * Null when nothing was typed.
     *
     * @throws DomainException PROCEDURE_CODE_TOO_LONG
     */
    public static function fromInput(?string $value): ?self
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value ?? ''));

        return $value === '' ? null : new self($value);
    }

    /** The key two codes may not share: case ignored. */
    public function key(): string
    {
        return mb_strtolower($this->value);
    }
}
