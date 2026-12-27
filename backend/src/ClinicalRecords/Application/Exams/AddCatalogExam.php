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
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Adds an active exam to a group of the catalog, with catalog.manage
 * (RN-PRO-020). Answers the whole group, at its new version.
 *
 * @phpstan-import-type ExamGroupData from ExamGroupView
 */
#[RequiresPermission(ExamCatalogRules::MANAGE)]
final readonly class AddCatalogExam
{
    public function __construct(
        private Authorizer $authorizer,
        private ExamCatalogRules $rules,
        private ExamGroupRepository $groups,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return ExamGroupData
     *
     * @throws DomainException FORBIDDEN, EXAM_GROUP_NOT_FOUND, VERSION_CONFLICT, EXAM_GROUP_EXAMS_LIMIT or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $groupId, int $version, ?string $name): array
    {
        $this->authorizer->check($actor, new Permission(ExamCatalogRules::MANAGE));
        $examName = $this->rules->examName($name);

        return $this->transactions->transactional(function () use ($actor, $groupId, $version, $examName): array {
            $group = $this->groups->get($groupId);
            $exam = $group->addExam($version, Uuid::generate($this->clock), $examName);
            $this->groups->save($group);

            $this->audit->record(new AuditEntry('clinical.catalog_exam_added', 'clinical.catalog_exam', $exam->id, $actor->userId, [
                'group' => $group->name()->value,
                'name' => $exam->name->value,
            ]));

            return ExamGroupView::of($group);
        });
    }
}
