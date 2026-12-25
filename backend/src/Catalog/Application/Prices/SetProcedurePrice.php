<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Prices;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Domain\Prices\PriceRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Catalog\Domain\ValueObject\Price;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Sets the price of a procedure in a price table, or takes it away with null,
 * with catalog.manage (RN-CAT-003, 004, 015, 020). Plans already made keep
 * their copied value (RN-CAT-005).
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class SetProcedurePrice
{
    public function __construct(
        private Authorizer $authorizer,
        private PriceTableRepository $tables,
        private ProcedureRepository $procedures,
        private PriceRepository $prices,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @return array{table_id: string, procedure_id: string, price_cents: int|null}
     *
     * @throws DomainException FORBIDDEN, PRICE_TABLE_NOT_FOUND, PROCEDURE_NOT_FOUND or VALIDATION_FAILED
     */
    public function handle(Actor $actor, Uuid $tableId, Uuid $procedureId, ?int $cents): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        $violations = new Violations;
        $price = $cents === null ? null : $violations->collect('price_cents', static fn (): Price => new Price($cents));
        $violations->throwIfAny();

        return $this->transactions->transactional(function () use ($actor, $tableId, $procedureId, $price): array {
            $table = $this->tables->get($tableId);
            $procedure = $this->procedures->get($procedureId);
            $before = $this->prices->priceOf($table->id(), $procedure->id());
            $this->prices->set($table, $procedure->id(), $price);

            $this->audit->record(new AuditEntry('catalog.price_changed', 'catalog.procedure', $procedure->id(), $actor->userId, [
                'table_id' => $table->id()->value,
                'table' => $table->name()->value,
                'price_cents' => $price?->cents(),
                'price_cents_before' => $before?->cents(),
            ]));

            return ['table_id' => $table->id()->value, 'procedure_id' => $procedure->id()->value, 'price_cents' => $price?->cents()];
        });
    }
}
