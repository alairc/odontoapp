<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Procedures;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Application\ProcedureInput;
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
 * Changes a procedure, with catalog.manage: name, code, TUSS, group, active
 * or inactive (RN-CAT-002, RN-CAT-006, RN-CAT-016, RN-CAT-020).
 *
 * @phpstan-import-type ProcedureData from CatalogView
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class ChangeProcedure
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
     * @return ProcedureData
     *
     * @throws DomainException FORBIDDEN, PROCEDURE_NOT_FOUND, VALIDATION_FAILED, PROCEDURE_GROUP_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $procedureId, int $version, ProcedureInput $input): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        return $this->transactions->transactional(function () use ($actor, $procedureId, $version, $input): array {
            $procedure = $this->procedures->get($procedureId);
            $before = CatalogView::procedure($procedure);
            $fields = $this->rules->procedure($procedureId, $input);
            $procedure->change($version, $fields->groupId, $fields->name, $fields->code, $fields->tuss, $fields->active);
            $this->groups->lock($procedure->groupId());
            $this->procedures->save($procedure);
            $after = CatalogView::procedure($procedure);

            $this->audit->record(new AuditEntry('catalog.procedure_changed', 'catalog.procedure', $procedure->id(), $actor->userId, ProcedureAudit::change($before, $after)));

            return $after;
        });
    }
}
