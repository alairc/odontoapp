<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\Groups;

use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A group of procedures of the clinic (RN-CAT-001). Its name is unique in the
 * clinic and may change; it is removed only when empty, counting the inactive
 * procedures (RN-CAT-017).
 */
final class ProcedureGroup extends AggregateRoot
{
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private CatalogName $name,
    ) {}

    public static function create(Uuid $id, Uuid $clinicId, CatalogName $name): self
    {
        return new self($id, $clinicId, $name);
    }

    public static function restore(Uuid $id, Uuid $clinicId, CatalogName $name, int $version): self
    {
        $group = new self($id, $clinicId, $name);
        $group->restoreVersion($version);

        return $group;
    }

    /** @throws DomainException VERSION_CONFLICT */
    public function rename(int $seenVersion, CatalogName $name): void
    {
        $this->assertVersion($seenVersion);
        $this->name = $name;
    }

    /**
     * @param  int  $procedures  the procedures of the group, active or inactive, not the removed ones
     *
     * @throws DomainException VERSION_CONFLICT or PROCEDURE_GROUP_NOT_EMPTY
     */
    public function assertRemovable(int $seenVersion, int $procedures): void
    {
        $this->assertVersion($seenVersion);

        if ($procedures > 0) {
            throw DomainException::businessRule('PROCEDURE_GROUP_NOT_EMPTY', 'Só é possível excluir um grupo sem procedimentos. Mova ou exclua os procedimentos dele, inclusive os inativos.');
        }
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function clinicId(): Uuid
    {
        return $this->clinicId;
    }

    public function name(): CatalogName
    {
        return $this->name;
    }
}
