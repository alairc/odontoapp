<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Procedures;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Application\ProcedureInput;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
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
 * Creates a procedure, active, with catalog.manage (RN-CAT-002, RN-CAT-020).
 * Its group is locked, so it cannot be removed at the same time (RN-CAT-017).
 *
 * @phpstan-import-type ProcedureData from CatalogView
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class CreateProcedure
{
    public function __construct(
        private Authorizer $authorizer,
        private CatalogRules $rules,
        private ProcedureGroupRepository $groups,
        private ProcedureRepository $procedures,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return ProcedureData
     *
     * @throws DomainException FORBIDDEN, VALIDATION_FAILED or PROCEDURE_GROUP_NOT_FOUND
     */
    public function handle(Actor $actor, ProcedureInput $input): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        $id = Uuid::generate($this->clock);
        $fields = $this->rules->procedure($id, $input);
        $procedure = Procedure::create($id, $this->tenant->clinicId(), $fields->groupId, $fields->name, $fields->code, $fields->tuss);

        return $this->transactions->transactional(function () use ($actor, $procedure): array {
            $this->groups->lock($procedure->groupId());
            $this->procedures->save($procedure);
            $data = CatalogView::procedure($procedure);

            $this->audit->record(new AuditEntry('catalog.procedure_created', 'catalog.procedure', $procedure->id(), $actor->userId, ProcedureAudit::fields($data)));

            return $data;
        });
    }
}
