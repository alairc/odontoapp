<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure\Persistence;

use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The PriceTables contract over the price table repository (PRD-005 §3). */
final readonly class PostgresPriceTables implements PriceTables
{
    public function __construct(private PriceTableRepository $tables) {}

    public function activeTables(): array
    {
        $active = array_filter($this->tables->all(), static fn (PriceTable $table): bool => $table->isActive());

        return array_values(array_map(static fn (PriceTable $table): array => [
            'id' => $table->id()->value,
            'name' => $table->name()->value,
            'particular' => $table->isParticular(),
        ], $active));
    }

    public function table(Uuid $tableId): ?array
    {
        try {
            $table = $this->tables->get($tableId);
        } catch (DomainException) {
            return null;
        }

        return ['id' => $table->id()->value, 'name' => $table->name()->value, 'active' => $table->isActive(), 'particular' => $table->isParticular()];
    }

    public function names(array $tableIds): array
    {
        $asked = array_map(static fn (Uuid $id): string => $id->value, $tableIds);
        $names = [];

        foreach ($this->tables->all() as $table) {
            if (in_array($table->id()->value, $asked, true)) {
                $names[$table->id()->value] = $table->name()->value;
            }
        }

        return $names;
    }

    public function particularId(): ?string
    {
        foreach ($this->tables->all() as $table) {
            if ($table->isParticular()) {
                return $table->id()->value;
            }
        }

        return null;
    }
}
