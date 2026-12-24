<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Persistence;

use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use OdontoApp\ClinicalRecords\Domain\Exams\CatalogExam;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use stdClass;

/**
 * clinical.exam_groups and clinical.catalog_exams under RLS: a group of
 * another clinic is never found (ADR-0004). Saving upserts the exams, which
 * are never deleted (D-082).
 */
final readonly class PostgresExamGroupRepository implements ExamGroupRepository
{
    public const string TABLE = 'clinical.exam_groups';

    public const string EXAMS = 'clinical.catalog_exams';

    public function __construct(private DatabaseManager $db) {}

    public function get(Uuid $id): ExamGroup
    {
        $row = $this->db->connection()->table(self::TABLE)->where('group_id', $id->value)->first();

        if (! $row instanceof stdClass) {
            throw DomainException::notFound('EXAM_GROUP_NOT_FOUND', 'Grupo de exames não encontrado.');
        }

        return self::restore($row, $this->examsOf([$id->value])[$id->value] ?? []);
    }

    public function save(ExamGroup $group): void
    {
        try {
            $this->saveGroupRow($group);
        } catch (UniqueConstraintViolationException) {
            throw self::duplicated('EXAM_GROUP_DUPLICATED', 'Já existe um grupo com este nome.');
        }

        $rows = array_map(static fn (CatalogExam $exam): array => [
            'exam_id' => $exam->id->value,
            'group_id' => $group->id()->value,
            'clinic_id' => $group->clinicId()->value,
            'name' => $exam->name->value,
            'name_key' => $exam->name->key(),
            'active' => $exam->active,
        ], $group->exams());

        if ($rows !== []) {
            try {
                $this->db->connection()->table(self::EXAMS)->upsert($rows, ['exam_id'], ['name', 'name_key', 'active']);
            } catch (UniqueConstraintViolationException) {
                throw self::duplicated('CATALOG_EXAM_DUPLICATED', 'Já existe um exame com este nome neste grupo.');
            }
        }

        $group->markPersisted();
    }

    public function remove(ExamGroup $group): void
    {
        $deleted = $this->db->connection()->table(self::TABLE)
            ->where('group_id', $group->id()->value)
            ->where('version', $group->version())
            ->delete();

        self::assertOne($deleted);
    }

    public function all(): array
    {
        $rows = $this->db->connection()->table(self::TABLE)->orderBy('name_key')->orderBy('group_id')->get();
        $ids = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $ids[] = (string) $row->group_id;
        }

        $exams = $this->examsOf($ids);
        $groups = [];

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $groups[] = self::restore($row, $exams[(string) $row->group_id] ?? []);
        }

        return $groups;
    }

    public function catalogExams(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $exams = [];
        $rows = $this->db->connection()->table(self::EXAMS)
            ->whereIn('exam_id', array_map(static fn (Uuid $id): string => $id->value, $ids))
            ->get(['exam_id', 'name', 'active']);

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $exams[(string) $row->exam_id] = new CatalogExam(new Uuid((string) $row->exam_id), CatalogName::exam((string) $row->name), (bool) $row->active);
        }

        return $exams;
    }

    public function nameTaken(string $key, Uuid $except): bool
    {
        return $this->db->connection()->table(self::TABLE)
            ->where('name_key', $key)
            ->where('group_id', '<>', $except->value)
            ->exists();
    }

    /**
     * @throws UniqueConstraintViolationException when another group of the clinic took the name
     * @throws DomainException VERSION_CONFLICT
     */
    private function saveGroupRow(ExamGroup $group): void
    {
        $row = ['name' => $group->name()->value, 'name_key' => $group->name()->key()];

        if ($group->version() === 0) {
            $this->db->connection()->table(self::TABLE)->insert([
                ...$row,
                'group_id' => $group->id()->value,
                'clinic_id' => $group->clinicId()->value,
                'version' => 1,
            ]);

            return;
        }

        $updated = $this->db->connection()->table(self::TABLE)
            ->where('group_id', $group->id()->value)
            ->where('version', $group->version())
            ->update([...$row, 'version' => $group->version() + 1]);

        self::assertOne($updated);
    }

    /** Another write took the name after the use case checked it. */
    private static function duplicated(string $code, string $message): DomainException
    {
        return DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', new Violation($code, $message, 'name'));
    }

    /**
     * @param  list<string>  $groupIds
     * @return array<string, list<CatalogExam>> group id => exams
     */
    private function examsOf(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        $exams = [];
        $rows = $this->db->connection()->table(self::EXAMS)
            ->whereIn('group_id', $groupIds)
            ->orderBy('name_key')
            ->orderBy('exam_id')
            ->get(['exam_id', 'group_id', 'name', 'active']);

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $exams[(string) $row->group_id][] = new CatalogExam(new Uuid((string) $row->exam_id), CatalogName::exam((string) $row->name), (bool) $row->active);
        }

        return $exams;
    }

    /**
     * @param  list<CatalogExam>  $exams
     */
    private static function restore(stdClass $row, array $exams): ExamGroup
    {
        return ExamGroup::restore(
            new Uuid((string) $row->group_id),
            new Uuid((string) $row->clinic_id),
            CatalogName::group((string) $row->name),
            $exams,
            (int) $row->version,
        );
    }

    /**
     * @throws DomainException VERSION_CONFLICT
     */
    private static function assertOne(int $rows): void
    {
        if ($rows !== 1) {
            throw DomainException::conflict('VERSION_CONFLICT', 'Este registro foi alterado por outra pessoa. Recarregue e tente de novo.');
        }
    }
}
