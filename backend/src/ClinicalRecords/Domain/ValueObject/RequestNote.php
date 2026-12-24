<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The note of an exam request (RN-PRO-021): optional, up to 1,000 characters
 * (T-209). Line breaks stay, as "\n"; the text is trimmed at both ends. Blank
 * means no note: use fromInput().
 */
final readonly class RequestNote
{
    public const int MAX_LENGTH = 1000;

    public string $value;

    /**
     * @throws DomainException EXAM_REQUEST_NOTE_TOO_LONG
     */
    private function __construct(string $value)
    {
        if (mb_strlen($value) > self::MAX_LENGTH) {
            throw DomainException::businessRule('EXAM_REQUEST_NOTE_TOO_LONG', 'A observação pode ter no máximo 1.000 caracteres.');
        }

        $this->value = $value;
    }

    /**
     * The note typed, or null when blank.
     *
     * @throws DomainException EXAM_REQUEST_NOTE_TOO_LONG
     */
    public static function fromInput(?string $value): ?self
    {
        $normalized = Normalizer::normalize(str_replace(["\r\n", "\r"], "\n", $value ?? ''), Normalizer::FORM_C);
        $value = trim($normalized === false ? '' : $normalized);

        return $value === '' ? null : new self($value);
    }
}
