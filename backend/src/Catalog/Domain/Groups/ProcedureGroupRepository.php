<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\Groups;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The procedure groups of the current clinic (RN-CAT-001). */
interface ProcedureGroupRepository
{
    /** @throws DomainException PROCEDURE_GROUP_NOT_FOUND (404) */
    public function get(Uuid $id): ProcedureGroup;

    /**
     * The group, locked until the transaction ends: a group being removed and
     * a procedure being put in it wait for each other (RN-CAT-017).
     *
     * @throws DomainException PROCEDURE_GROUP_NOT_FOUND (404)
     */
    public function lock(Uuid $id): ProcedureGroup;

    /** @throws DomainException VERSION_CONFLICT, or VALIDATION_FAILED when another group took the name */
    public function save(ProcedureGroup $group): void;

    /** @throws DomainException VERSION_CONFLICT */
    public function remove(ProcedureGroup $group): void;

    /**
     * Every group of the clinic, by name.
     *
     * @return list<ProcedureGroup>
     */
    public function all(): array;

    /** Whether another group of the clinic has this name key (CatalogName::key()). */
    public function nameTaken(string $key, Uuid $except): bool;
}
