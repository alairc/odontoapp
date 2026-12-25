<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Catalog\Domain\Prices\PricedProcedure;
use OdontoApp\Catalog\Domain\Prices\PriceRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\ValueObject\Price;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/**
 * catalog.procedure_prices under RLS (ADR-0004). Prices of removed
 * procedures are never read (RN-CAT-016).
 */
final readonly class PostgresPriceRepository implements PriceRepository
{
    public const string TABLE = 'catalog.procedure_prices';

    public function __construct(private DatabaseManager $db) {}

    public function pricesOf(Uuid $tableId): array
    {
        $prices = [];

        foreach ($this->query()->where('table_id', $tableId->value)->get(['procedure_id', 'price_cents']) as $row) {
            /** @var stdClass $row */
            $prices[(string) $row->procedure_id] = new Price((int) $row->price_cents);
        }

        return $prices;
    }

    public function priceOf(Uuid $tableId, Uuid $procedureId): ?Price
    {
        $cents = $this->query()->where('table_id', $tableId->value)->where('procedure_id', $procedureId->value)->value('price_cents');

        return $cents === null ? null : new Price((int) $cents);
    }

    public function set(PriceTable $table, Uuid $procedureId, ?Price $price): void
    {
        $key = ['table_id' => $table->id()->value, 'procedure_id' => $procedureId->value];

        if (! $price instanceof Price) {
            $this->query()->where($key)->delete();

            return;
        }

        $this->query()->upsert([[...$key, 'clinic_id' => $table->clinicId()->value, 'price_cents' => $price->cents()]], ['table_id', 'procedure_id'], ['price_cents']);
    }

    public function priced(Uuid $tableId, ?Uuid $groupId, array $procedureIds, bool $withInactive): array
    {
        $query = $this->pricedQuery($tableId)->orderBy('p.name_key')->orderBy('p.procedure_id');

        if ($groupId instanceof Uuid) {
            $query->where('p.group_id', $groupId->value);
        }

        if ($procedureIds !== []) {
            $query->whereIn('p.procedure_id', array_map(static fn (Uuid $id): string => $id->value, $procedureIds));
        }

        if (! $withInactive) {
            $query->where('p.active', true);
        }

        return array_values(array_map(
            static fn (stdClass $row): PricedProcedure => new PricedProcedure(new Uuid((string) $row->procedure_id), (string) $row->name, (bool) $row->active, new Price((int) $row->price_cents)),
            $query->get(['p.procedure_id', 'p.name', 'p.active', 'pp.price_cents'])->all(),
        ));
    }

    public function lock(Uuid $tableId, array $procedureIds): array
    {
        if ($procedureIds === []) {
            return [];
        }

        $prices = [];
        $rows = $this->pricedQuery($tableId)
            ->whereIn('p.procedure_id', array_map(static fn (Uuid $id): string => $id->value, $procedureIds))
            ->lockForUpdate()
            ->get(['p.procedure_id', 'pp.price_cents']);

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $prices[(string) $row->procedure_id] = new Price((int) $row->price_cents);
        }

        return $prices;
    }

    private function query(): Builder
    {
        return $this->db->connection()->table(self::TABLE);
    }

    /** The prices of the table joined to the procedures not removed. */
    private function pricedQuery(Uuid $tableId): Builder
    {
        return $this->db->connection()->table(self::TABLE.' as pp')
            ->join(PostgresProcedureRepository::TABLE.' as p', 'p.procedure_id', '=', 'pp.procedure_id')
            ->where('pp.table_id', $tableId->value)
            ->whereNull('p.removed_at');
    }
}
