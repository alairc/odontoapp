<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The procedures of the current clinic a plan may offer, for other modules
 * (rule 1, PRD-005 §3): only the active ones with a price in the chosen
 * table; a price of R$ 0,00 counts, no price does not (RN-CAT-015, CA-CAT-004,
 * RN-PLA-003). The plan copies name and price (RN-CAT-005).
 *
 * @phpstan-type OfferedProcedure array{id: string, name: string, group_id: string, group_name: string, price_cents: int}
 */
interface ProcedureCatalog
{
    /**
     * The offered procedures of the table whose name (accents and case
     * ignored), code or TUSS code contains the text, of the group if given;
     * by group name and then by name, at most `limit` of them.
     *
     * @return list<OfferedProcedure>
     */
    public function offered(Uuid $tableId, string $text, ?Uuid $groupId, int $limit): array;

    /**
     * One procedure as the table offers it now, or null when it is removed,
     * inactive, without a price there or another clinic's.
     *
     * @return OfferedProcedure|null
     */
    public function offeredProcedure(Uuid $tableId, Uuid $procedureId): ?array;
}
