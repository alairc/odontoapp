<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\PriceTables;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Application\CatalogView;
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
 * Renames, inactivates or reactivates a price table, with catalog.manage; the
 * Particular is only renamed (RN-CAT-013, RN-CAT-020).
 *
 * @phpstan-import-type PriceTableData from CatalogView
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class ChangePriceTable
{
    public function __construct(
        private Authorizer $authorizer,
        private CatalogRules $rules,
        private PriceTableRepository $tables,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @return PriceTableData
     *
     * @throws DomainException FORBIDDEN, PRICE_TABLE_NOT_FOUND, VALIDATION_FAILED, PRICE_TABLE_PROTECTED or VERSION_CONFLICT
     */
    public function handle(Actor $actor, Uuid $tableId, int $version, ?string $name, bool $active): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        return $this->transactions->transactional(function () use ($actor, $tableId, $version, $name, $active): array {
            $table = $this->tables->get($tableId);
            $nameBefore = $table->name()->value;
            $activeBefore = $table->isActive();
            $table->change($version, $this->rules->priceTableName($tableId, $name), $active);
            $this->tables->save($table);

            $this->audit->record(new AuditEntry('catalog.price_table_changed', 'catalog.price_table', $table->id(), $actor->userId, [
                'name' => $table->name()->value,
                'active' => $table->isActive(),
                'name_before' => $nameBefore,
                'active_before' => $activeBefore,
            ]));

            return CatalogView::priceTable($table);
        });
    }
}
