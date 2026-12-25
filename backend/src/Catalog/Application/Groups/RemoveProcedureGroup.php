<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Groups;

use OdontoApp\Catalog\Application\CatalogRules;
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
 * Removes an empty procedure group, with catalog.manage (RN-CAT-017,
 * RN-CAT-020). The group is locked first, so a procedure put in it at the same
 * time is either counted or refused.
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class RemoveProcedureGroup
{
    public function __construct(
        private Authorizer $authorizer,
        private ProcedureGroupRepository $groups,
        private ProcedureRepository $procedures,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PROCEDURE_GROUP_NOT_FOUND, VERSION_CONFLICT or PROCEDURE_GROUP_NOT_EMPTY
     */
    public function handle(Actor $actor, Uuid $groupId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        $this->transactions->transactional(function () use ($actor, $groupId, $version): void {
            $group = $this->groups->lock($groupId);
            $group->assertRemovable($version, $this->procedures->countByGroup()[$group->id()->value] ?? 0);
            $this->groups->remove($group);

            $this->audit->record(new AuditEntry('catalog.procedure_group_removed', 'catalog.procedure_group', $group->id(), $actor->userId, [
                'name' => $group->name()->value,
            ]));
        });
    }
}
