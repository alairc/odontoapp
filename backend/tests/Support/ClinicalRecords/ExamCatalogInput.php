<?php

declare(strict_types=1);

namespace Tests\Support\ClinicalRecords;

use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Exam catalog groups stored straight through the repository, for fixtures (saved once: version 1). */
final class ExamCatalogInput
{
    /**
     * @param  array<string, bool>  $exams  name => active
     * @return array{group: Uuid, exams: array<string, Uuid>}
     */
    public static function stored(Uuid $clinicId, string $name = 'Radiografias', array $exams = []): array
    {
        $clock = app(Clock::class);
        $groupId = Uuid::generate($clock);
        $examIds = [];
        $group = ExamGroup::create($groupId, $clinicId, CatalogName::group($name));

        foreach ($exams as $examName => $active) {
            $examIds[$examName] = Uuid::generate($clock);
            $group->addExam(0, $examIds[$examName], CatalogName::exam($examName));

            if (! $active) {
                $group->changeExam(0, $examIds[$examName], CatalogName::exam($examName), false);
            }
        }

        InTenant::run($clinicId, static fn () => app(ExamGroupRepository::class)->save($group));

        return ['group' => $groupId, 'exams' => $examIds];
    }
}
