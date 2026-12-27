<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * A text typed on a plan, normalized (NFC, line breaks as "\n", repeated
 * spaces and blank edges removed): the description of an item, one line of
 * up to 200 characters (RN-PLA-010); the notes of the plan, up to 1,000
 * (RN-PLA-004); the reason of a refusal, up to 500 (RN-PLA-024).
 */
final readonly class PlanText
{
    public const int DESCRIPTION_MAX_LENGTH = 200;

    public const int NOTES_MAX_LENGTH = 1_000;

    public const int REASON_MAX_LENGTH = 500;

    private function __construct(public string $value) {}

    /**
     * @throws DomainException TEXT_REQUIRED or TEXT_TOO_LONG
     */
    public static function description(string $value): self
    {
        $text = self::clean(str_replace("\n", ' ', self::lines($value)));

        if ($text === '') {
            throw DomainException::businessRule('TEXT_REQUIRED', 'Preencha este campo.');
        }

        return self::limited($text, self::DESCRIPTION_MAX_LENGTH);
    }

    /**
     * @throws DomainException TEXT_TOO_LONG
     */
    public static function notes(?string $value): ?self
    {
        return self::optional($value, self::NOTES_MAX_LENGTH);
    }

    /**
     * @throws DomainException TEXT_TOO_LONG
     */
    public static function reason(?string $value): ?self
    {
        return self::optional($value, self::REASON_MAX_LENGTH);
    }

    /**
     * A reason that must be given (RN-PLA-027, RN-PLA-040, RN-PLA-041).
     *
     * @throws DomainException REASON_REQUIRED or TEXT_TOO_LONG
     */
    public static function requiredReason(?string $value): self
    {
        return self::reason($value) ?? throw DomainException::businessRule('REASON_REQUIRED', 'Informe o motivo.');
    }

    private static function optional(?string $value, int $max): ?self
    {
        if ($value === null) {
            return null;
        }

        $lines = array_map(self::clean(...), explode("\n", self::lines($value)));
        $text = trim(implode("\n", $lines));

        return $text === '' ? null : self::limited($text, $max);
    }

    private static function limited(string $text, int $max): self
    {
        if (mb_strlen($text) > $max) {
            throw DomainException::businessRule('TEXT_TOO_LONG', "Use no máximo {$max} caracteres.");
        }

        return new self($text);
    }

    private static function lines(string $value): string
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);

        if ($normalized === false) {
            throw DomainException::businessRule('TEXT_INVALID', 'Texto inválido.');
        }

        return str_replace(["\r\n", "\r"], "\n", $normalized);
    }

    private static function clean(string $line): string
    {
        return trim((string) preg_replace('/[^\S\n]+/u', ' ', $line));
    }
}
