<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Domain\ValueObject;

/**
 * Paper of the printed clinical documents (RN-PRO-045, D-085): A5, the
 * legacy's, or A4. The clinic chooses it in Dados da clínica.
 */
enum PaperSize: string
{
    case A5 = 'A5';
    case A4 = 'A4';

    /** A clinic that never chose prints in A5 (RN-PRO-045). */
    public static function default(): self
    {
        return self::A5;
    }
}
