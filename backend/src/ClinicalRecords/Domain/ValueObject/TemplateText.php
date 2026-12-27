<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A line of an evolution template: the name of a category (up to 100
 * characters) or a phrase (up to 250, as in the legacy), on one line, spaces
 * collapsed (RN-PRO-003, T-196).
 */
final readonly class TemplateText
{
    public const int CATEGORY_MAX_LENGTH = 100;

    public const int PHRASE_MAX_LENGTH = 250;

    public string $value;

    /**
     * @throws DomainException TEMPLATE_TEXT_REQUIRED or TEMPLATE_TEXT_TOO_LONG
     */
    private function __construct(string $value, int $maxLength)
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
        $value = trim((string) preg_replace('/\s+/u', ' ', $normalized === false ? '' : $normalized));

        if ($value === '') {
            throw DomainException::businessRule('TEMPLATE_TEXT_REQUIRED', 'Preencha o texto.');
        }

        if (mb_strlen($value) > $maxLength) {
            throw DomainException::businessRule('TEMPLATE_TEXT_TOO_LONG', "O texto pode ter no máximo {$maxLength} caracteres.");
        }

        $this->value = $value;
    }

    /**
     * @throws DomainException TEMPLATE_TEXT_REQUIRED or TEMPLATE_TEXT_TOO_LONG
     */
    public static function categoryName(string $value): self
    {
        return new self($value, self::CATEGORY_MAX_LENGTH);
    }

    /**
     * @throws DomainException TEMPLATE_TEXT_REQUIRED or TEMPLATE_TEXT_TOO_LONG
     */
    public static function phrase(string $value): self
    {
        return new self($value, self::PHRASE_MAX_LENGTH);
    }

    /** The key two names of the clinic may not share: case and accents ignored. */
    public function key(): string
    {
        $decomposed = Normalizer::normalize(mb_strtolower($this->value), Normalizer::FORM_D);

        return (string) preg_replace('/\p{Mn}/u', '', $decomposed === false ? '' : $decomposed);
    }
}
