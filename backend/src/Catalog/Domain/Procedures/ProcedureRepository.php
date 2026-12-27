<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\Procedures;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The procedures of the current clinic, without the removed ones (RN-CAT-002, RN-CAT-016). */
interface ProcedureRepository
{
    /** @throws DomainException PROCEDURE_NOT_FOUND (404), also when removed */
    public function get(Uuid $id): Procedure;

    /**
     * Inserts, changes or removes (logically) the procedure.
     *
     * @throws DomainException VERSION_CONFLICT, or VALIDATION_FAILED when another procedure took the name or the code
     */
    public function save(Procedure $procedure): void;

    /**
     * Inserts new procedures in one go, for the default catalog (RN-CAT-011).
     *
     * @param  list<Procedure>  $procedures
     */
    public function addAll(array $procedures): void;

    /**
     * The procedures that match, by group name and then by name (RN-CAT-019).
     *
     * @return list<Procedure>
     */
    public function search(ProcedureFilter $filter): array;

    /**
     * How many procedures each group has, active or inactive, not the removed ones.
     *
     * @return array<string, int> group id => procedures
     */
    public function countByGroup(): array;

    /** Whether another procedure of the clinic has this name key (CatalogName::key()). */
    public function nameTaken(string $key, Uuid $except): bool;

    /** Whether another procedure of the clinic has this code key (ProcedureCode::key()). */
    public function codeTaken(string $key, Uuid $except): bool;
}
