<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroup;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Tenancy\TenantContext;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Creates a group of the exam catalog, with catalog.manage (RN-PRO-020).
 *
 * @phpstan-import-type ExamGroupData from ExamGroupView
 */
#[RequiresPermission(ExamCatalogRules::MANAGE)]
final readonly class CreateExamGroup
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamCatalogRules $rules,
        private ExamGroupRepository $groups,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return ExamGroupData
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED
     */
    public function handle(Actor $actor, ?string $name): array
    {
        $this->authorizer->check($actor, new Permission(ExamCatalogRules::MANAGE));

        $id = Uuid::generate($this->clock);
        $group = ExamGroup::create($id, $this->tenant->clinicId(), $this->rules->groupName($id, $name));

        return $this->transactions->transactional(function () use ($actor, $group): array {
            $this->groups->save($group);

            $this->audit->record(new AuditEntry('clinical.exam_group_created', 'clinical.exam_group', $group->id(), $actor->userId, [
                'name' => $group->name()->value,
            ]));

            return ExamGroupView::of($group);
        });
    }
}
