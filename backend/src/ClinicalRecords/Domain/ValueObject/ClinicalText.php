<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The text of an evolution or of an addendum (RN-PRO-001, RN-PRO-002):
 * required, up to 5,000 characters. Unlike FreeText, line breaks stay: a text
 * built from templates has one line per phrase (RN-PRO-003). Line endings
 * become "\n" and the text is trimmed at both ends.
 */
final readonly class ClinicalText
{
    public const int MAX_LENGTH = 5000;

    public string $value;

    /**
     * @throws DomainException CLINICAL_TEXT_REQUIRED or CLINICAL_TEXT_TOO_LONG
     */
    public function __construct(string $value)
    {
        $normalized = Normalizer::normalize(str_replace(["\r\n", "\r"], "\n", $value), Normalizer::FORM_C);
        $value = trim($normalized === false ? '' : $normalized);

        if ($value === '') {
            throw DomainException::businessRule('CLINICAL_TEXT_REQUIRED', 'Escreva o texto da evolução.');
        }

        if (mb_strlen($value) > self::MAX_LENGTH) {
            throw DomainException::businessRule('CLINICAL_TEXT_TOO_LONG', 'O texto pode ter no máximo 5.000 caracteres.');
        }

        $this->value = $value;
    }
}
