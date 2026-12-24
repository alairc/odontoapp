<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Renames, inactivates or reactivates an exam of the catalog, with
 * catalog.manage (RN-PRO-020). Requests already made keep the name they
 * copied. Answers the whole group, at its new version.
 *
 * @phpstan-import-type ExamGroupData from ExamGroupView
 */
#[RequiresPermission(ExamCatalogRules::MANAGE)]
final readonly class ChangeCatalogExam
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamCatalogRules $rules,
        private ExamGroupRepository $groups,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @return ExamGroupData
     *
     * @throws DomainException FORBIDDEN, EXAM_GROUP_NOT_FOUND, CATALOG_EXAM_NOT_FOUND, VERSION_CONFLICT or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $groupId, Uuid $examId, int $version, ?string $name, bool $active): array
    {
        $this->authorizer->check($actor, new Permission(ExamCatalogRules::MANAGE));
        $examName = $this->rules->examName($name);

        return $this->transactions->transactional(function () use ($actor, $groupId, $examId, $version, $examName, $active): array {
            $group = $this->groups->get($groupId);
            $before = $group->exam($examId);
            $exam = $group->changeExam($version, $examId, $examName, $active);
            $this->groups->save($group);

            $this->audit->record(new AuditEntry('clinical.catalog_exam_changed', 'clinical.catalog_exam', $exam->id, $actor->userId, [
                'group' => $group->name()->value,
                'name_before' => $before->name->value,
                'name' => $exam->name->value,
                'active_before' => $before->active,
                'active' => $exam->active,
            ]));

            return ExamGroupView::of($group);
        });
    }
}
