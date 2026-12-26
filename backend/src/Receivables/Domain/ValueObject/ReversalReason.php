<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Why a payment was reversed (RN-FIN-014): required, up to 500 characters,
 * normalized (NFC, line breaks as "\n", repeated spaces and blank edges
 * removed).
 */
final readonly class ReversalReason
{
    public const int MAX_LENGTH = 500;

    public string $value;

    /**
     * @throws DomainException REVERSAL_REASON_REQUIRED or TEXT_TOO_LONG
     */
    public function __construct(string $value)
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $normalized === false ? '' : $normalized));
        $text = trim(implode("\n", array_map(static fn (string $line): string => trim((string) preg_replace('/[^\S\n]+/u', ' ', $line)), $lines)));

        if ($text === '') {
            throw DomainException::businessRule('REVERSAL_REASON_REQUIRED', 'Informe o motivo do estorno.');
        }

        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw DomainException::businessRule('TEXT_TOO_LONG', 'Use no máximo '.self::MAX_LENGTH.' caracteres.');
        }

        $this->value = $text;
    }
}
