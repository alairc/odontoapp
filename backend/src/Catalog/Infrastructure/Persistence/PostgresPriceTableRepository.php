<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/**
 * catalog.price_tables under RLS: a table of another clinic is never found
 * (ADR-0004). The database also keeps one Particular per clinic, always active.
 */
final readonly class PostgresPriceTableRepository implements PriceTableRepository
{
    public const string TABLE = 'catalog.price_tables';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): PriceTable
    {
        $row = $this->query()->where('table_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('PRICE_TABLE_NOT_FOUND', 'Tabela de preço não encontrada.');
        }

        return self::restore($row);
    }

    public function save(PriceTable $table): void
    {
        $row = ['name' => $table->name()->value, 'name_key' => $table->name()->key(), 'active' => $table->isActive()];

        try {
            if ($table->version() === 0) {
                $this->query()->insert([
                    ...$row,
                    'table_id' => $table->id()->value,
                    'clinic_id' => $table->clinicId()->value,
                    'particular' => $table->isParticular(),
                    'version' => 1,
                ]);
            } else {
                CatalogRows::assertOne($this->query()
                    ->where('table_id', $table->id()->value)
                    ->where('version', $table->version())
                    ->update([...$row, 'version' => $table->version() + 1]));
            }
        } catch (UniqueConstraintViolationException) {
            throw CatalogRows::taken(new Violation('PRICE_TABLE_DUPLICATED', 'Já existe uma tabela de preço com este nome.', 'name'));
        }

        $table->markPersisted();
    }

    public function remove(PriceTable $table): void
    {
        CatalogRows::assertOne($this->query()
            ->where('table_id', $table->id()->value)
            ->where('version', $table->version())
            ->where('particular', false)
            ->delete());
    }

    public function all(): array
    {
        return array_values(array_map(
            static fn (stdClass $row): PriceTable => self::restore($row),
            $this->query()->orderByDesc('particular')->orderBy('name_key')->orderBy('table_id')->get()->all(),
        ));
    }

    public function nameTaken(string $key, Uuid $except): bool
    {
        return $this->query()->where('name_key', $key)->where('table_id', '<>', $except->value)->exists();
    }

    private function query(): Builder
    {
        return $this->db->connection()->table(self::TABLE);
    }

    private static function restore(stdClass $row): PriceTable
    {
        return PriceTable::restore(
            new Uuid((string) $row->table_id),
            new Uuid((string) $row->clinic_id),
            CatalogName::priceTable((string) $row->name),
            (bool) $row->active,
            (bool) $row->particular,
            (int) $row->version,
        );
    }
}
