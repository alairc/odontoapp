<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use OdontoApp\Catalog\Contracts\ProcedureCatalog;
use OdontoApp\Catalog\Domain\Procedures\ProcedureFilter;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/**
 * The ProcedureCatalog contract (PRD-005 §3): active procedures, not removed,
 * with a price in the table, under RLS.
 *
 * @phpstan-import-type OfferedProcedure from ProcedureCatalog
 */
final readonly class PostgresProcedureCatalog implements ProcedureCatalog
{
    private const array COLUMNS = ['p.procedure_id', 'p.name', 'p.group_id', 'g.name as group_name', 'pp.price_cents'];

    public function __construct(private DatabaseManager $db) {}

    public function offered(Uuid $tableId, string $text, ?Uuid $groupId, int $limit): array
    {
        $query = $this->query($tableId)->orderBy('g.name_key')->orderBy('p.name_key')->orderBy('p.procedure_id')->limit(max(1, $limit));
        $text = (new ProcedureFilter($text))->text;

        if ($groupId instanceof Uuid) {
            $query->where('p.group_id', $groupId->value);
        }

        if ($text !== '') {
            CatalogRows::matching($query, $text);
        }

        return array_values(array_map(static fn (stdClass $row): array => self::offer($row), $query->get(self::COLUMNS)->all()));
    }

    public function offeredProcedure(Uuid $tableId, Uuid $procedureId): ?array
    {
        $row = $this->query($tableId)->where('p.procedure_id', $procedureId->value)->first(self::COLUMNS);

        return $row instanceof stdClass ? self::offer($row) : null;
    }

    private function query(Uuid $tableId): Builder
    {
        return $this->db->connection()->table(PostgresPriceRepository::TABLE.' as pp')
            ->join(PostgresProcedureRepository::TABLE.' as p', 'p.procedure_id', '=', 'pp.procedure_id')
            ->join(PostgresProcedureGroupRepository::TABLE.' as g', 'g.group_id', '=', 'p.group_id')
            ->where('pp.table_id', $tableId->value)
            ->whereNull('p.removed_at')
            ->where('p.active', true);
    }

    /** @return OfferedProcedure */
    private static function offer(stdClass $row): array
    {
        return [
            'id' => (string) $row->procedure_id,
            'name' => (string) $row->name,
            'group_id' => (string) $row->group_id,
            'group_name' => (string) $row->group_name,
            'price_cents' => (int) $row->price_cents,
        ];
    }
}
