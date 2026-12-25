<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Groups;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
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
 * Renames a procedure group, with catalog.manage (RN-CAT-001, RN-CAT-020).
 *
 * @phpstan-import-type ProcedureGroupData from CatalogView
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class RenameProcedureGroup
{
    public function __construct(
        private Authorizer $authorizer,
        private CatalogRules $rules,
        private ProcedureGroupRepository $groups,
        private ProcedureRepository $procedures,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @return ProcedureGroupData
     *
     * @throws DomainException FORBIDDEN, PROCEDURE_GROUP_NOT_FOUND, VALIDATION_FAILED or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $groupId, int $version, ?string $name): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        return $this->transactions->transactional(function () use ($actor, $groupId, $version, $name): array {
            $group = $this->groups->get($groupId);
            $before = $group->name()->value;
            $group->rename($version, $this->rules->groupName($groupId, $name));
            $this->groups->save($group);

            $this->audit->record(new AuditEntry('catalog.procedure_group_renamed', 'catalog.procedure_group', $group->id(), $actor->userId, [
                'from' => $before,
                'to' => $group->name()->value,
            ]));

            return CatalogView::group($group, $this->procedures->countByGroup()[$group->id()->value] ?? 0);
        });
    }
}
