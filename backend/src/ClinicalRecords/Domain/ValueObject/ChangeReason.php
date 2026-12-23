<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\ValueObject;

use Normalizer;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Why a clinical record was corrected (RN-PRO-004) or annulled (RN-PRO-005):
 * required, up to 500 characters, spaces collapsed.
 */
final readonly class ChangeReason
{
    public const int MAX_LENGTH = 500;

    public string $value;

    /**
     * @throws DomainException REASON_REQUIRED or REASON_TOO_LONG
     */
    public function __construct(string $value)
    {
        $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
        $value = trim((string) preg_replace('/\s+/u', ' ', $normalized === false ? '' : $normalized));

        if ($value === '') {
            throw DomainException::businessRule('REASON_REQUIRED', 'Informe o motivo.');
        }

        if (mb_strlen($value) > self::MAX_LENGTH) {
            throw DomainException::businessRule('REASON_TOO_LONG', 'O motivo pode ter no máximo 500 caracteres.');
        }

        $this->value = $value;
    }
}
