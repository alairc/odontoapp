<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\PriceTables;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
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
 * Removes a health insurance price table, with catalog.manage; the Particular
 * never (RN-CAT-013, RN-CAT-020). A table a patient or a plan uses is only
 * inactivated (RN-CAT-014): that check comes with the patient's insurance (C-3)
 * and TreatmentPlans; until then no one can use a table.
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class RemovePriceTable
{
    public function __construct(
        private Authorizer $authorizer,
        private PriceTableRepository $tables,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, PRICE_TABLE_NOT_FOUND, VERSION_CONFLICT or PRICE_TABLE_PROTECTED
     */
    public function handle(Actor $actor, Uuid $tableId, int $version): void
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        $this->transactions->transactional(function () use ($actor, $tableId, $version): void {
            $table = $this->tables->get($tableId);
            $table->assertRemovable($version);
            $this->tables->remove($table);

            $this->audit->record(new AuditEntry('catalog.price_table_removed', 'catalog.price_table', $table->id(), $actor->userId, [
                'name' => $table->name()->value,
            ]));
        });
    }
}
