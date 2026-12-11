<?php

declare(strict_types=1);

namespace OdontoApp\Clinics\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A short text typed by a person (street, district, company name): normalized
 * (NFC), surrounding and repeated spaces removed, required and limited in length.
 * Errors use the generic codes TEXT_REQUIRED and TEXT_TOO_LONG; the caller gives the field.
 */
final readonly class FreeText
{
    public string $value;

    public function __construct(string $value, int $maxLength)
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);

        if ($normalized === false) {
            throw DomainException::businessRule('TEXT_INVALID', 'Texto inválido.');
        }

        $value = trim((string) preg_replace('/\s+/u', ' ', $normalized));

        if ($value === '') {
            throw DomainException::businessRule('TEXT_REQUIRED', 'Preencha este campo.');
        }

        if (mb_strlen($value) > $maxLength) {
            throw DomainException::businessRule('TEXT_TOO_LONG', "Use no máximo {$maxLength} caracteres.");
        }

        $this->value = $value;
    }

    /** An optional field: blank becomes null. */
    public static function optional(?string $value, int $maxLength): ?self
    {
        return $value === null || trim($value) === '' ? null : new self($value, $maxLength);
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
