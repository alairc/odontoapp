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
 * Renames a group of the exam catalog, with catalog.manage (RN-PRO-020).
 *
 * @phpstan-import-type ExamGroupData from ExamGroupView
 */
#[RequiresPermission(ExamCatalogRules::MANAGE)]
final readonly class RenameExamGroup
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
     * @throws DomainException FORBIDDEN, EXAM_GROUP_NOT_FOUND, VERSION_CONFLICT or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $groupId, int $version, ?string $name): array
    {
        $this->authorizer->check($actor, new Permission(ExamCatalogRules::MANAGE));

        return $this->transactions->transactional(function () use ($actor, $groupId, $version, $name): array {
            $group = $this->groups->get($groupId);
            $before = $group->name()->value;
            $group->rename($version, $this->rules->groupName($groupId, $name));
            $this->groups->save($group);

            $this->audit->record(new AuditEntry('clinical.exam_group_renamed', 'clinical.exam_group', $group->id(), $actor->userId, [
                'from' => $before,
                'to' => $group->name()->value,
            ]));

            return ExamGroupView::of($group);
        });
    }
}
