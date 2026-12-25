<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Domain\PriceTables;

use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A price table of the clinic (RN-CAT-003, RN-CAT-013): the Particular, which
 * every clinic has, or one per health insurance. Its name is unique in the
 * clinic; it is active or inactive. The Particular may be renamed, but is never
 * inactivated nor removed.
 */
final class PriceTable extends AggregateRoot
{
    public const string PARTICULAR_NAME = 'Particular';

    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private CatalogName $name,
        private bool $active,
        private readonly bool $particular,
    ) {}

    public static function particular(Uuid $id, Uuid $clinicId): self
    {
        return new self($id, $clinicId, CatalogName::priceTable(self::PARTICULAR_NAME), true, true);
    }

    public static function insurance(Uuid $id, Uuid $clinicId, CatalogName $name): self
    {
        return new self($id, $clinicId, $name, true, false);
    }

    public static function restore(Uuid $id, Uuid $clinicId, CatalogName $name, bool $active, bool $particular, int $version): self
    {
        $table = new self($id, $clinicId, $name, $active, $particular);
        $table->restoreVersion($version);

        return $table;
    }

    /**
     * Renames, inactivates or reactivates the table (RN-CAT-013).
     *
     * @throws DomainException VERSION_CONFLICT or PRICE_TABLE_PROTECTED
     */
    public function change(int $seenVersion, CatalogName $name, bool $active): void
    {
        $this->assertVersion($seenVersion);

        if ($this->particular && ! $active) {
            throw self::protected();
        }

        $this->name = $name;
        $this->active = $active;
    }

    /**
     * @throws DomainException VERSION_CONFLICT or PRICE_TABLE_PROTECTED
     */
    public function assertRemovable(int $seenVersion): void
    {
        $this->assertVersion($seenVersion);

        if ($this->particular) {
            throw self::protected();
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

    public function isActive(): bool
    {
        return $this->active;
    }

    public function isParticular(): bool
    {
        return $this->particular;
    }

    private static function protected(): DomainException
    {
        return DomainException::businessRule('PRICE_TABLE_PROTECTED', 'A tabela Particular não pode ser inativada nem excluída. Ela pode ser renomeada.');
    }
}
