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

/** Removes an empty group of the exam catalog, with catalog.manage (D-082). */
#[RequiresPermission(ExamCatalogRules::MANAGE)]
final readonly class RemoveExamGroup
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamGroupRepository $groups,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, EXAM_GROUP_NOT_FOUND, VERSION_CONFLICT or EXAM_GROUP_NOT_EMPTY
     */
    public function handle(Actor $actor, Uuid $groupId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(ExamCatalogRules::MANAGE));

        $this->transactions->transactional(function () use ($actor, $groupId, $version): void {
            $group = $this->groups->get($groupId);
            $group->assertRemovable($version);
            $this->groups->remove($group);

            $this->audit->record(new AuditEntry('clinical.exam_group_removed', 'clinical.exam_group', $group->id(), $actor->userId, [
                'name' => $group->name()->value,
            ]));
        });
    }
}
