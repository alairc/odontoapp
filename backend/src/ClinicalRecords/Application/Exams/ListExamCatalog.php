<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The exam catalog of the clinic: groups by name, each with its exams, active
 * and inactive (RN-PRO-020).
 *
 * @phpstan-import-type ExamGroupData from ExamGroupView
 */
#[NoPermissionRequired(reason: 'The catalog holds names of exams, with no patient data: whoever requests exams and whoever manages the catalog reads it (T-207).')]
final readonly class ListExamCatalog
{
    public function __construct(private ExamGroupRepository $groups) {}

    /**
     * @return list<ExamGroupData>
     */
    public function handle(): array
    {
        return array_map(static fn (ExamGroup $group): array => ExamGroupView::of($group), $this->groups->all());
    }
}
