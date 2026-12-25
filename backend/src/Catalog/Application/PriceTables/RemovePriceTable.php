<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\PriceTables;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Patients\Contracts\ClinicPatients;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Removes a health insurance price table, with catalog.manage; the Particular
 * never (RN-CAT-013, RN-CAT-020). A table a patient has, even a removed one,
 * is only inactivated (RN-CAT-014, CA-CAT-007); the plans join this check
 * when TreatmentPlans exists.
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class RemovePriceTable
{
    public function __construct(
        private Authorizer $authorizer,
        private PriceTableRepository $tables,
        private ClinicPatients $patients,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PRICE_TABLE_NOT_FOUND, VERSION_CONFLICT, PRICE_TABLE_PROTECTED or PRICE_TABLE_IN_USE
     */
    public function handle(Actor $actor, Uuid $tableId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        $this->transactions->transactional(function () use ($actor, $tableId, $version): void {
            $table = $this->tables->get($tableId);
            $table->assertRemovable($version);

            if ($this->patients->anyWithPriceTable($table->id())) {
                throw DomainException::businessRule('PRICE_TABLE_IN_USE', 'Esta tabela é usada por pacientes. Inative-a em vez de excluir.');
            }

            $this->tables->remove($table);

            $this->audit->record(new AuditEntry('catalog.price_table_removed', 'catalog.price_table', $table->id(), $actor->userId, [
                'name' => $table->name()->value,
            ]));
        });
    }
}
