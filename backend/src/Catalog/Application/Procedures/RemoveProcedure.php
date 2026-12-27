<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Procedures;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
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
 * Removes a procedure logically, with catalog.manage (RN-CAT-016, RN-CAT-020).
 * While TreatmentPlans does not exist no plan uses it; then a procedure used
 * in a plan is only inactivated (RN-CAT-009).
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class RemoveProcedure
{
    public function __construct(
        private Authorizer $authorizer,
        private ProcedureRepository $procedures,
        private TransactionManager $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PROCEDURE_NOT_FOUND or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $procedureId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        $this->transactions->transactional(function () use ($actor, $procedureId, $version): void {
            $procedure = $this->procedures->get($procedureId);
            $procedure->remove($version, $this->clock->now());
            $this->procedures->save($procedure);

            $this->audit->record(new AuditEntry('catalog.procedure_removed', 'catalog.procedure', $procedure->id(), $actor->userId, [
                'name' => $procedure->name()->value,
            ]));
        });
    }
}
