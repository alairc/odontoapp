<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Aggregate\AggregateRoot;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * A group of the clinic's exam catalog, with its exams (RN-PRO-020, D-082).
 * An exam always lives in a group and never leaves it; it is inactivated, not
 * deleted. Two exams of a group never share a name (case and accents ignored).
 * Only an empty group may be removed.
 */
final class ExamGroup extends AggregateRoot
{
    public const int MAX_EXAMS = 200;

    /**
     * @param  list<CatalogExam>  $exams
     */
    private function __construct(
        private readonly Uuid $id,
        private readonly Uuid $clinicId,
        private CatalogName $name,
        private array $exams,
    ) {}

    public static function create(Uuid $id, Uuid $clinicId, CatalogName $name): self
    {
        return new self($id, $clinicId, $name, []);
    }

    /**
     * @param  list<CatalogExam>  $exams
     */
    public static function restore(Uuid $id, Uuid $clinicId, CatalogName $name, array $exams, int $version): self
    {
        $group = new self($id, $clinicId, $name, $exams);
        $group->restoreVersion($version);

        return $group;
    }

    /**
     * @throws DomainException VERSION_CONFLICT
     */
    public function rename(int $seenVersion, CatalogName $name): void
    {
        $this->assertVersion($seenVersion);
        $this->name = $name;
    }

    /**
     * @throws DomainException VERSION_CONFLICT, EXAM_GROUP_EXAMS_LIMIT or VALIDATION_FAILED (CATALOG_EXAM_DUPLICATED)
     */
    public function addExam(int $seenVersion, Uuid $examId, CatalogName $name): CatalogExam
    {
        $this->assertVersion($seenVersion);

        if (count($this->exams) >= self::MAX_EXAMS) {
            throw DomainException::businessRule('EXAM_GROUP_EXAMS_LIMIT', 'Um grupo pode ter no máximo 200 exames.');
        }

        $this->assertNameFree($name, $examId);
        $exam = new CatalogExam($examId, $name, true);
        $this->exams[] = $exam;

        return $exam;
    }

    /**
     * Renames, inactivates or reactivates an exam of the group (RN-PRO-020).
     *
     * @throws DomainException VERSION_CONFLICT, CATALOG_EXAM_NOT_FOUND or VALIDATION_FAILED (CATALOG_EXAM_DUPLICATED)
     */
    public function changeExam(int $seenVersion, Uuid $examId, CatalogName $name, bool $active): CatalogExam
    {
        $this->assertVersion($seenVersion);
        $index = $this->indexOf($examId);
        $this->assertNameFree($name, $examId);

        $exam = new CatalogExam($examId, $name, $active);
        $exams = $this->exams;
        $exams[$index] = $exam;
        $this->exams = array_values($exams);

        return $exam;
    }

    /**
     * @throws DomainException VERSION_CONFLICT or EXAM_GROUP_NOT_EMPTY
     */
    public function assertRemovable(int $seenVersion): void
    {
        $this->assertVersion($seenVersion);

        if ($this->exams !== []) {
            throw DomainException::businessRule('EXAM_GROUP_NOT_EMPTY', 'Só é possível remover um grupo sem exames. Inative os exames que não usa mais.');
        }
    }

    /** @throws DomainException CATALOG_EXAM_NOT_FOUND */
    public function exam(Uuid $examId): CatalogExam
    {
        return $this->exams[$this->indexOf($examId)];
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

    /**
     * @return list<CatalogExam> by name (case and accents ignored)
     */
    public function exams(): array
    {
        $exams = $this->exams;
        usort($exams, static fn (CatalogExam $a, CatalogExam $b): int => [$a->name->key(), $a->id->value] <=> [$b->name->key(), $b->id->value]);

        return $exams;
    }

    /** @throws DomainException CATALOG_EXAM_NOT_FOUND */
    private function indexOf(Uuid $examId): int
    {
        foreach ($this->exams as $index => $exam) {
            if ($exam->id->value === $examId->value) {
                return $index;
            }
        }

        throw DomainException::notFound('CATALOG_EXAM_NOT_FOUND', 'Exame não encontrado.');
    }

    /** @throws DomainException VALIDATION_FAILED (CATALOG_EXAM_DUPLICATED) */
    private function assertNameFree(CatalogName $name, Uuid $except): void
    {
        foreach ($this->exams as $exam) {
            if ($exam->id->value !== $except->value && $exam->name->key() === $name->key()) {
                throw DomainException::businessRule(
                    'VALIDATION_FAILED',
                    'Há dados inválidos. Corrija os campos indicados.',
                    new Violation('CATALOG_EXAM_DUPLICATED', 'Já existe um exame com este nome neste grupo.', 'name'),
                );
            }
        }
    }
}
