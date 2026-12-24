<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Exams;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The exam catalog of the current clinic (RN-PRO-020). */
interface ExamGroupRepository
{
    /**
     * @throws DomainException EXAM_GROUP_NOT_FOUND (404)
     */
    public function get(Uuid $id): ExamGroup;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function save(ExamGroup $group): void;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function remove(ExamGroup $group): void;

    /**
     * Every group with its exams, by name.
     *
     * @return list<ExamGroup>
     */
    public function all(): array;

    /**
     * The catalog exams of the clinic among the given ones, active or not;
     * the others are left out.
     *
     * @param  list<Uuid>  $ids
     * @return array<string, CatalogExam> exam id => exam
     */
    public function catalogExams(array $ids): array;

    /** Whether another group of the clinic has this name key (CatalogName::key()). */
    public function nameTaken(string $key, Uuid $except): bool;
}
