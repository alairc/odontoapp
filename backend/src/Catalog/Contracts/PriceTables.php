<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Contracts;

use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The price tables of the current clinic, for other modules (rule 1,
 * PRD-005 §3): the patient's insurance is chosen among the active ones
 * (RN-PAC-008), and so is a new plan's table (RN-PLA-003). A table inactivated
 * later stays with whoever has it, shown as inactive (RN-CAT-014).
 */
interface PriceTables
{
    /**
     * The active tables of the clinic: the Particular first, then by name.
     *
     * @return list<array{id: string, name: string, particular: bool}>
     */
    public function activeTables(): array;

    /**
     * A table of the clinic, active or not; null when it does not exist or is another clinic's.
     *
     * @return array{id: string, name: string, active: bool, particular: bool}|null
     */
    public function table(Uuid $tableId): ?array;

    /** The id of the clinic's Particular table, which a new plan suggests (RN-CAT-014). */
    public function particularId(): ?string;
}
