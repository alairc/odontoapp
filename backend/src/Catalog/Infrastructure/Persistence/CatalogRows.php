<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure\Persistence;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;

/** What the catalog repositories share: conflicts and LIKE escaping. */
final class CatalogRows
{
    /** @throws DomainException VERSION_CONFLICT */
    public static function assertOne(int $rows): void
    {
        if ($rows !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }
    }

    /** Another write took the name or the code after the use case checked it. */
    public static function taken(Violation $violation): DomainException
    {
        return DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', $violation);
    }

    /** "%", "_" and "\" typed by the user are searched as themselves. */
    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
