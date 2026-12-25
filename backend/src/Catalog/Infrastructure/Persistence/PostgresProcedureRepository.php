<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\Procedures\ProcedureFilter;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Domain\ValueObject\ProcedureCode;
use OdontoApp\Catalog\Domain\ValueObject\TussCode;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\Shared\Infrastructure\Persistence\Timestamp;
use stdClass;

/**
 * catalog.procedures under RLS: a procedure of another clinic is never found
 * (ADR-0004). A removed one is never read again (RN-CAT-016); the database
 * keeps names and codes unique among the others.
 */
final readonly class PostgresProcedureRepository implements ProcedureRepository
{
    public const string TABLE = 'catalog.procedures';

    private const array COLUMNS = ['procedure_id', 'clinic_id', 'group_id', 'name', 'code', 'tuss_code', 'active', 'version'];

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): Procedure
    {
        $row = $this->current()->where('procedure_id', $id->value)->first(self::COLUMNS);

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('PROCEDURE_NOT_FOUND', 'Procedimento não encontrado.');
        }

        return self::restore($row);
    }

    public function save(Procedure $procedure): void
    {
        try {
            if ($procedure->version() === 0) {
                $this->table()->insert(self::row($procedure));
            } else {
                CatalogRows::assertOne($this->current()
                    ->where('procedure_id', $procedure->id()->value)
                    ->where('version', $procedure->version())
                    ->update([...self::fields($procedure), 'removed_at' => Timestamp::ofNullable($procedure->removedAt()), 'version' => $procedure->version() + 1]));
            }
        } catch (UniqueConstraintViolationException $taken) {
            throw CatalogRows::taken(str_contains($taken->getMessage(), 'procedures_code_unique') ? CatalogRules::codeTaken() : CatalogRules::nameTaken());
        }

        $procedure->markPersisted();
    }

    public function addAll(array $procedures): void
    {
        if ($procedures === []) {
            return;
        }

        $this->table()->insert(array_map(static fn (Procedure $procedure): array => self::row($procedure), $procedures));

        foreach ($procedures as $procedure) {
            $procedure->markPersisted();
        }
    }

    public function search(ProcedureFilter $filter): array
    {
        $query = $this->db->connection()->table(self::TABLE.' as p')
            ->join(PostgresProcedureGroupRepository::TABLE.' as g', 'g.group_id', '=', 'p.group_id')
            ->whereNull('p.removed_at')
            ->orderBy('g.name_key')
            ->orderBy('p.name_key')
            ->orderBy('p.procedure_id');

        if (! $filter->withInactive) {
            $query->where('p.active', true);
        }

        if ($filter->groupId instanceof Uuid) {
            $query->where('p.group_id', $filter->groupId->value);
        }

        if ($filter->text !== '') {
            $contains = '%'.CatalogRows::escapeLike($filter->text).'%';
            $query->where(static fn (Builder $matches) => $matches
                ->whereRaw('unaccent(lower(p.name)) LIKE unaccent(lower(?))', [$contains])
                ->orWhereRaw('lower(p.code) LIKE lower(?)', [$contains])
                ->orWhere('p.tuss_code', 'like', $contains));
        }

        return array_values(array_map(
            static fn (stdClass $row): Procedure => self::restore($row),
            $query->get(array_map(static fn (string $column): string => 'p.'.$column, self::COLUMNS))->all(),
        ));
    }

    public function countByGroup(): array
    {
        $counts = [];

        foreach ($this->current()->groupBy('group_id')->selectRaw('group_id, count(*) as procedures')->get() as $row) {
            /** @var stdClass $row */
            $counts[(string) $row->group_id] = (int) $row->procedures;
        }

        return $counts;
    }

    public function nameTaken(string $key, Uuid $except): bool
    {
        return $this->current()->where('name_key', $key)->where('procedure_id', '<>', $except->value)->exists();
    }

    public function codeTaken(string $key, Uuid $except): bool
    {
        return $this->current()->where('code_key', $key)->where('procedure_id', '<>', $except->value)->exists();
    }

    private function table(): Builder
    {
        return $this->db->connection()->table(self::TABLE);
    }

    /** The procedures not removed. */
    private function current(): Builder
    {
        return $this->table()->whereNull('removed_at');
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(Procedure $procedure): array
    {
        return [
            ...self::fields($procedure),
            'procedure_id' => $procedure->id()->value,
            'clinic_id' => $procedure->clinicId()->value,
            'version' => 1,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fields(Procedure $procedure): array
    {
        return [
            'group_id' => $procedure->groupId()->value,
            'name' => $procedure->name()->value,
            'name_key' => $procedure->name()->key(),
            'code' => $procedure->code()?->value,
            'code_key' => $procedure->code()?->key(),
            'tuss_code' => $procedure->tuss()?->value,
            'active' => $procedure->isActive(),
        ];
    }

    private static function restore(stdClass $row): Procedure
    {
        return Procedure::restore(
            new Uuid((string) $row->procedure_id),
            new Uuid((string) $row->clinic_id),
            new Uuid((string) $row->group_id),
            CatalogName::procedure((string) $row->name),
            ProcedureCode::fromInput(is_string($row->code) ? $row->code : null),
            TussCode::fromInput(is_string($row->tuss_code) ? $row->tuss_code : null),
            (bool) $row->active,
            (int) $row->version,
        );
    }
}
