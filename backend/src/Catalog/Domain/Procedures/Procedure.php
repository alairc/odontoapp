<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\Procedures;

use DateTimeImmutable;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Domain\ValueObject\ProcedureCode;
use OdontoApp\Catalog\Domain\ValueObject\TussCode;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A procedure of the clinic's catalog (RN-CAT-002), always in a group. It is
 * inactivated and reactivated at any time (RN-CAT-006); removing it is logical:
 * it leaves the lists, the search and the new plans (RN-CAT-016). Its prices
 * live in the price tables (RN-CAT-003).
 */
final class Procedure extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private Uuid $groupId,
        private CatalogName $name,
        private ?ProcedureCode $code,
        private ?TussCode $tuss,
        private bool $active,
        private ?DateTimeImmutable $removedAt,
    ) {}

    public static function create(Uuid $id, Uuid $clinicId, Uuid $groupId, CatalogName $name, ?ProcedureCode $code, ?TussCode $tuss): self
    {
        return new self($id, $clinicId, $groupId, $name, $code, $tuss, true, null);
    }

    public static function restore(
        Uuid $id,
        Uuid $clinicId,
        Uuid $groupId,
        CatalogName $name,
        ?ProcedureCode $code,
        ?TussCode $tuss,
        bool $active,
        int $version,
    ): self {
        $procedure = new self($id, $clinicId, $groupId, $name, $code, $tuss, $active, null);
        $procedure->restoreVersion($version);

        return $procedure;
    }

    /**
     * Changes every field at once, as the form shows them (RN-CAT-002, RN-CAT-006).
     *
     * @throws DomainException VERSION_CONFLICT
     */
    public function change(int $seenVersion, Uuid $groupId, CatalogName $name, ?ProcedureCode $code, ?TussCode $tuss, bool $active): void
    {
        $this->assertVersion($seenVersion);
        $this->groupId = $groupId;
        $this->name = $name;
        $this->code = $code;
        $this->tuss = $tuss;
        $this->active = $active;
    }

    /**
     * Removes it logically (RN-CAT-016).
     *
     * @throws DomainException VERSION_CONFLICT
     */
    public function remove(int $seenVersion, DateTimeImmutable $at): void
    {
        $this->assertVersion($seenVersion);
        $this->removedAt = $at;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function groupId(): Uuid
    {
        return $this->groupId;
    }

    public function name(): CatalogName
    {
        return $this->name;
    }

    public function code(): ?ProcedureCode
    {
        return $this->code;
    }

    public function tuss(): ?TussCode
    {
        return $this->tuss;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    /** When it was removed, if it was in this unit of work. */
    public function removedAt(): ?DateTimeImmutable
    {
        return $this->removedAt;
    }
}
