<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A name in the procedure catalog, on one line, spaces collapsed: a group's or
 * a price table's (3 to 100 characters, RN-CAT-001, RN-CAT-013) or a
 * procedure's (5 to 150, RN-CAT-002). Two names of the same kind may not share
 * the key: case and accents ignored.
 */
final readonly class CatalogName
{
    public const int GROUP_MIN_LENGTH = 3;

    public const int GROUP_MAX_LENGTH = 100;

    public const int PROCEDURE_MIN_LENGTH = 5;

    public const int PROCEDURE_MAX_LENGTH = 150;

    public const int PRICE_TABLE_MIN_LENGTH = 3;

    public const int PRICE_TABLE_MAX_LENGTH = 100;

    public string $value;

    /**
     * @throws DomainException CATALOG_NAME_REQUIRED, CATALOG_NAME_TOO_SHORT or CATALOG_NAME_TOO_LONG
     */
    private function __construct(string $value, int $minLength, int $maxLength)
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
        $value = trim((string) preg_replace('/\s+/u', ' ', $normalized === false ? '' : $normalized));

        if ($value === '') {
            throw DomainException::businessRule('CATALOG_NAME_REQUIRED', 'Informe o nome.');
        }

        if (mb_strlen($value) < $minLength) {
            throw DomainException::businessRule('CATALOG_NAME_TOO_SHORT', "O nome precisa ter pelo menos {$minLength} caracteres.");
        }

        if (mb_strlen($value) > $maxLength) {
            throw DomainException::businessRule('CATALOG_NAME_TOO_LONG', "O nome pode ter no máximo {$maxLength} caracteres.");
        }

        $this->value = $value;
    }

    /** @throws DomainException CATALOG_NAME_REQUIRED, CATALOG_NAME_TOO_SHORT or CATALOG_NAME_TOO_LONG */
    public static function group(string $value): self
    {
        return new self($value, self::GROUP_MIN_LENGTH, self::GROUP_MAX_LENGTH);
    }

    /** @throws DomainException CATALOG_NAME_REQUIRED, CATALOG_NAME_TOO_SHORT or CATALOG_NAME_TOO_LONG */
    public static function procedure(string $value): self
    {
        return new self($value, self::PROCEDURE_MIN_LENGTH, self::PROCEDURE_MAX_LENGTH);
    }

    /** @throws DomainException CATALOG_NAME_REQUIRED, CATALOG_NAME_TOO_SHORT or CATALOG_NAME_TOO_LONG */
    public static function priceTable(string $value): self
    {
        return new self($value, self::PRICE_TABLE_MIN_LENGTH, self::PRICE_TABLE_MAX_LENGTH);
    }

    /** The key two names may not share: case and accents ignored. */
    public function key(): string
    {
        $decomposed = Normalizer::normalize(mb_strtolower($this->value), Normalizer::FORM_D);

        return (string) preg_replace('/\p{Mn}/u', '', $decomposed === false ? '' : $decomposed);
    }
}
