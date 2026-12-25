<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroup;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/** catalog.procedure_groups under RLS: a group of another clinic is never found (ADR-0004). */
final readonly class PostgresProcedureGroupRepository implements ProcedureGroupRepository
{
    public const string TABLE = 'catalog.procedure_groups';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): ProcedureGroup
    {
        return self::found($this->query()->where('group_id', $id->value)->first());
    }

    public function lock(Uuid $id): ProcedureGroup
    {
        return self::found($this->query()->where('group_id', $id->value)->lockForUpdate()->first());
    }

    public function save(ProcedureGroup $group): void
    {
        $row = ['name' => $group->name()->value, 'name_key' => $group->name()->key()];

        try {
            if ($group->version() === 0) {
                $this->query()->insert([...$row, 'group_id' => $group->id()->value, 'clinic_id' => $group->clinicId()->value, 'version' => 1]);
            } else {
                CatalogRows::assertOne($this->query()
                    ->where('group_id', $group->id()->value)
                    ->where('version', $group->version())
                    ->update([...$row, 'version' => $group->version() + 1]));
            }
        } catch (UniqueConstraintViolationException) {
            throw CatalogRows::taken(new Violation('PROCEDURE_GROUP_DUPLICATED', 'Já existe um grupo com este nome.', 'name'));
        }

        $group->markPersisted();
    }

    public function remove(ProcedureGroup $group): void
    {
        CatalogRows::assertOne($this->query()
            ->where('group_id', $group->id()->value)
            ->where('version', $group->version())
            ->delete());
    }

    public function all(): array
    {
        return array_values(array_map(
            static fn (stdClass $row): ProcedureGroup => self::restore($row),
            $this->query()->orderBy('name_key')->orderBy('group_id')->get()->all(),
        ));
    }

    public function nameTaken(string $key, Uuid $except): bool
    {
        return $this->query()->where('name_key', $key)->where('group_id', '<>', $except->value)->exists();
    }

    private function query(): Builder
    {
        return $this->db->connection()->table(self::TABLE);
    }

    /** @throws DomainException PROCEDURE_GROUP_NOT_FOUND */
    private static function found(mixed $row): ProcedureGroup
    {
        if (! $row instanceof stdClass) {
            throw DomainException::notFound('PROCEDURE_GROUP_NOT_FOUND', 'Grupo de procedimentos não encontrado.');
        }

        return self::restore($row);
    }

    private static function restore(stdClass $row): ProcedureGroup
    {
        return ProcedureGroup::restore(
            new Uuid((string) $row->group_id),
            new Uuid((string) $row->clinic_id),
            CatalogName::group((string) $row->name),
            (int) $row->version,
        );
    }
}
