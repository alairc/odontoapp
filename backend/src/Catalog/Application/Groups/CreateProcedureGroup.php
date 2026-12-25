<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Groups;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroup;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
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
 * Creates a procedure group, with catalog.manage (RN-CAT-001, RN-CAT-020).
 *
 * @phpstan-import-type ProcedureGroupData from CatalogView
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class CreateProcedureGroup
{
    public function __construct(
        private Authorizer $authorizer,
        private CatalogRules $rules,
        private ProcedureGroupRepository $groups,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return ProcedureGroupData
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED
     */
    public function handle(Actor $actor, ?string $name): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        $id = Uuid::generate($this->clock);
        $group = ProcedureGroup::create($id, $this->tenant->clinicId(), $this->rules->groupName($id, $name));

        return $this->transactions->transactional(function () use ($actor, $group): array {
            $this->groups->save($group);

            $this->audit->record(new AuditEntry('catalog.procedure_group_created', 'catalog.procedure_group', $group->id(), $actor->userId, [
                'name' => $group->name()->value,
            ]));

            return CatalogView::group($group, 0);
        });
    }
}
