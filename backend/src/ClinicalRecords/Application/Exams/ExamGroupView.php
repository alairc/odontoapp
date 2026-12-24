<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Domain\Exams\CatalogExam;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;

/**
 * A group of the exam catalog as the API shows it, its exams by name.
 *
 * @phpstan-type CatalogExamData array{id: string, name: string, active: bool}
 * @phpstan-type ExamGroupData array{id: string, name: string, exams: list<CatalogExamData>, version: int}
 */
final class ExamGroupView
{
    /**
     * @return ExamGroupData
     */
    public static function of(ExamGroup $group): array
    {
        return [
            'id' => $group->id()->value,
            'name' => $group->name()->value,
            'exams' => array_map(static fn (CatalogExam $exam): array => [
                'id' => $exam->id->value,
                'name' => $exam->name->value,
                'active' => $exam->active,
            ], $group->exams()),
            'version' => $group->version(),
        ];
    }
}
