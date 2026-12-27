<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure\Persistence;

use Illuminate\Database\Query\Builder;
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

    /**
     * Procedures ("p") whose name, without accents and case, code, without
     * case, or TUSS code contains the text (RN-CAT-019).
     */
    public static function matching(Builder $query, string $text): void
    {
        $contains = '%'.self::escapeLike($text).'%';
        $query->where(static fn (Builder $matches) => $matches
            ->whereRaw('unaccent(lower(p.name)) LIKE unaccent(lower(?))', [$contains])
            ->orWhereRaw('lower(p.code) LIKE lower(?)', [$contains])
            ->orWhere('p.tuss_code', 'like', $contains));
    }

    /** "%", "_" and "\" typed by the user are searched as themselves. */
    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
