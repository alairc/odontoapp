<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Audit;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;

/** The reason an operator's command or action records in the audit (RN-BKO-010, RN-BKO-016). */
final class AuditReason
{
    public const int MAX_LENGTH = 500;

    /**
     * @throws DomainException REASON_REQUIRED or REASON_TOO_LONG
     */
    public static function required(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw DomainException::businessRule('REASON_REQUIRED', 'Informe o motivo.', new Violation('REASON_REQUIRED', 'Informe o motivo.', 'reason'));
        }

        if (mb_strlen($reason) > self::MAX_LENGTH) {
            throw DomainException::businessRule('REASON_TOO_LONG', 'O motivo pode ter no máximo 500 caracteres.', new Violation('REASON_TOO_LONG', 'O motivo pode ter no máximo 500 caracteres.', 'reason'));
        }

        return $reason;
    }
}
