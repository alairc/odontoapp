<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\PriceTables;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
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
 * Creates a price table for a health insurance, active, with catalog.manage
 * (RN-CAT-003, RN-CAT-013, RN-CAT-020).
 *
 * @phpstan-import-type PriceTableData from CatalogView
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class CreatePriceTable
{
    public function __construct(
        private Authorizer $authorizer,
        private CatalogRules $rules,
        private PriceTableRepository $tables,
        private TransactionManager $transactions,
        private TenantContext $tenant,
        private AuditTrail $audit,
        private Clock $clock,
    ) {}

    /**
     * @return PriceTableData
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED
     */
    public function handle(Actor $actor, ?string $name): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        $id = Uuid::generate($this->clock);
        $table = PriceTable::insurance($id, $this->tenant->clinicId(), $this->rules->priceTableName($id, $name));

        return $this->transactions->transactional(function () use ($actor, $table): array {
            $this->tables->save($table);

            $this->audit->record(new AuditEntry('catalog.price_table_created', 'catalog.price_table', $table->id(), $actor->userId, [
                'name' => $table->name()->value,
            ]));

            return CatalogView::priceTable($table);
        });
    }
}
