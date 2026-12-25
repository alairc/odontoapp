<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A text of a prescription template, and later of a prescription item
 * (RN-PRO-040, RN-PRO-042, D-085): the name (5 to 150 characters, as in the
 * legacy) and the concentration and presentation (up to 250) on one line,
 * spaces collapsed; the posology and the description (up to 1,000) keep their
 * line breaks, trimmed at both ends. Optional fields left blank are null: use
 * the optional factories.
 */
final readonly class PrescriptionText
{
    public const int NAME_MIN_LENGTH = 5;

    public const int NAME_MAX_LENGTH = 150;

    public const int LINE_MAX_LENGTH = 250;

    public const int TEXT_MAX_LENGTH = 1000;

    public const int GUIDANCE_MAX_LENGTH = 2000;

    private function __construct(public string $value) {}

    /**
     * @throws DomainException PRESCRIPTION_TEXT_REQUIRED, PRESCRIPTION_TEXT_TOO_SHORT or PRESCRIPTION_TEXT_TOO_LONG
     */
    public static function name(string $value): self
    {
        $value = self::oneLine($value);

        if ($value === '') {
            throw DomainException::businessRule('PRESCRIPTION_TEXT_REQUIRED', 'Informe o nome.');
        }

        if (mb_strlen($value) < self::NAME_MIN_LENGTH) {
            throw DomainException::businessRule('PRESCRIPTION_TEXT_TOO_SHORT', 'O nome precisa ter pelo menos 5 caracteres.');
        }

        return new self(self::limited($value, self::NAME_MAX_LENGTH));
    }

    /**
     * The medicine of a prescription item (RN-PRO-042): required, on one line,
     * up to the length of a template name. It may be shorter than a template
     * name ("AAS"), because an item is also written by hand (T-221).
     *
     * @throws DomainException PRESCRIPTION_TEXT_REQUIRED or PRESCRIPTION_TEXT_TOO_LONG
     */
    public static function medication(string $value): self
    {
        $value = self::oneLine($value);

        if ($value === '') {
            throw DomainException::businessRule('PRESCRIPTION_TEXT_REQUIRED', 'Informe o medicamento.');
        }

        return new self(self::limited($value, self::NAME_MAX_LENGTH));
    }

    /**
     * A one-line field (concentration, presentation), or null when blank.
     *
     * @throws DomainException PRESCRIPTION_TEXT_TOO_LONG
     */
    public static function optionalLine(?string $value): ?self
    {
        $value = self::oneLine($value ?? '');

        return $value === '' ? null : new self(self::limited($value, self::LINE_MAX_LENGTH));
    }

    /**
     * A text with line breaks (posology, description), or null when blank.
     *
     * @throws DomainException PRESCRIPTION_TEXT_TOO_LONG
     */
    public static function optionalText(?string $value): ?self
    {
        $value = self::lines($value);

        return $value === '' ? null : new self(self::limited($value, self::TEXT_MAX_LENGTH));
    }

    /**
     * The general guidance of a prescription (RN-PRO-042), up to 2,000, with
     * its line breaks, or null when blank.
     *
     * @throws DomainException PRESCRIPTION_TEXT_TOO_LONG
     */
    public static function guidance(?string $value): ?self
    {
        $value = self::lines($value);

        return $value === '' ? null : new self(self::limited($value, self::GUIDANCE_MAX_LENGTH));
    }

    /**
     * The posology of an item copied from a template: the template's
     * posology, and its description on a line below (D-085).
     */
    public static function joined(?self $first, ?self $second): ?self
    {
        $parts = array_values(array_filter([$first?->value, $second?->value], is_string(...)));

        return $parts === [] ? null : new self(implode("\n", $parts));
    }

    /** The key two template names of a clinic may not share: case and accents ignored. */
    public function key(): string
    {
        $decomposed = Normalizer::normalize(mb_strtolower($this->value), Normalizer::FORM_D);

        return (string) preg_replace('/\p{Mn}/u', '', $decomposed === false ? '' : $decomposed);
    }

    private static function lines(?string $value): string
    {
        $normalized = Normalizer::normalize(str_replace(["\r\n", "\r"], "\n", $value ?? ''), Normalizer::FORM_C);

        return trim($normalized === false ? '' : $normalized);
    }

    private static function oneLine(string $value): string
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);

        return trim((string) preg_replace('/\s+/u', ' ', $normalized === false ? '' : $normalized));
    }

    /**
     * @throws DomainException PRESCRIPTION_TEXT_TOO_LONG
     */
    private static function limited(string $value, int $maxLength): string
    {
        if (mb_strlen($value) > $maxLength) {
            throw DomainException::businessRule('PRESCRIPTION_TEXT_TOO_LONG', 'O texto pode ter no máximo '.number_format($maxLength, 0, ',', '.').' caracteres.');
        }

        return $value;
    }
}
