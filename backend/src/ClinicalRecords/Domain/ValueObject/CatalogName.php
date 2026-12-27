<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A name in the exam catalog, on one line, spaces collapsed: a group's (1 to
 * 100 characters, as in the legacy) or an exam's (5 to 200, RN-PRO-020).
 */
final readonly class CatalogName
{
    public const int GROUP_MAX_LENGTH = 100;

    public const int EXAM_MIN_LENGTH = 5;

    public const int EXAM_MAX_LENGTH = 200;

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

    /**
     * @throws DomainException CATALOG_NAME_REQUIRED or CATALOG_NAME_TOO_LONG
     */
    public static function group(string $value): self
    {
        return new self($value, 1, self::GROUP_MAX_LENGTH);
    }

    /**
     * @throws DomainException CATALOG_NAME_REQUIRED, CATALOG_NAME_TOO_SHORT or CATALOG_NAME_TOO_LONG
     */
    public static function exam(string $value): self
    {
        return new self($value, self::EXAM_MIN_LENGTH, self::EXAM_MAX_LENGTH);
    }

    /** The key two names may not share: case and accents ignored. */
    public function key(): string
    {
        $decomposed = Normalizer::normalize(mb_strtolower($this->value), Normalizer::FORM_D);

        return (string) preg_replace('/\p{Mn}/u', '', $decomposed === false ? '' : $decomposed);
    }
}
