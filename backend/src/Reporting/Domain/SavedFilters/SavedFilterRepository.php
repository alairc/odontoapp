<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Domain\SavedFilters;

use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The saved filters of the current clinic, always of one user: another user's is not found (RN-REL-026). */
interface SavedFilterRepository
{
    /**
     * @throws DomainException SAVED_FILTER_NOT_FOUND (404)
     */
    public function get(Uuid $id, Uuid $userId): SavedFilter;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first, or VALIDATION_FAILED when it took the name
     */
    public function save(SavedFilter $filter): void;

    /** Nothing happens when it is gone already. */
    public function remove(SavedFilter $filter): void;

    /**
     * By report and name.
     *
     * @return list<SavedFilter>
     */
    public function of(Uuid $userId): array;

    /** How many the user has, holding the count until the transaction ends. */
    public function lockedCount(Uuid $userId): int;

    /** Whether another filter of the user in this report has the name key (FilterName::key()). */
    public function nameTaken(Uuid $userId, ReportKey $report, string $key, ?Uuid $except): bool;
}
