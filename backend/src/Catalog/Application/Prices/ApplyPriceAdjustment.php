<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Prices;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Domain\Prices\PriceRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\ValueObject\AdjustmentPercent;
use OdontoApp\Catalog\Domain\ValueObject\Price;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Audit\AuditEntry;
use OdontoApp\Shared\Application\Audit\AuditTrail;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * Confirms a price adjustment, with catalog.manage (RN-CAT-018): every line
 * or none. Each line carries the price the preview showed; if any price
 * changed since, nothing is saved and a new preview is asked. The adjustment
 * is one entry of the audit log, with the table, the percentage and the lines
 * before and after.
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class ApplyPriceAdjustment
{
    public const int MAX_ITEMS = 2_000;

    public function __construct(
        private Authorizer $authorizer,
        private PriceTableRepository $tables,
        private PriceRepository $prices,
        private TransactionManager $transactions,
        private AuditTrail $audit,
    ) {}

    /**
     * @param  list<AdjustmentItemInput>  $items
     * @return array{table_id: string, percent: string, adjusted: int}
     *
     * @throws DomainException FORBIDDEN, PRICE_TABLE_NOT_FOUND, VALIDATION_FAILED or ADJUSTMENT_STALE
     */
    public function handle(Actor $actor, Uuid $tableId, ?string $percent, array $items): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));

        [$adjustment, $lines] = self::checked($percent, $items);

        return $this->transactions->transactional(function () use ($actor, $tableId, $adjustment, $lines): array {
            $table = $this->tables->get($tableId);
            $current = $this->prices->lock($table->id(), array_map(static fn (array $line): Uuid => $line[0], $lines));

            foreach ($lines as [$procedureId, $before]) {
                if (($current[$procedureId->value] ?? null)?->cents() !== $before) {
                    throw DomainException::conflict('ADJUSTMENT_STALE', 'Algum preço mudou desde a prévia. Gere uma nova prévia.');
                }
            }

            $audited = [];

            foreach ($lines as [$procedureId, $before, $after]) {
                $this->prices->set($table, $procedureId, $after);
                $audited[] = ['procedure_id' => $procedureId->value, 'before_cents' => $before, 'after_cents' => $after->cents()];
            }

            $this->audit->record(new AuditEntry('catalog.prices_adjusted', 'catalog.price_table', $table->id(), $actor->userId, [
                'table' => $table->name()->value,
                'percent' => $adjustment->value(),
                'procedures' => count($audited),
                'items' => json_encode($audited, JSON_THROW_ON_ERROR),
            ]));

            return ['table_id' => $table->id()->value, 'percent' => $adjustment->value(), 'adjusted' => count($audited)];
        });
    }

    /**
     * Every problem of the request at once (RN-GER-008).
     *
     * @param  list<AdjustmentItemInput>  $items
     * @return array{0: AdjustmentPercent, 1: list<array{0: Uuid, 1: int, 2: Price}>}
     *
     * @throws DomainException VALIDATION_FAILED
     */
    private static function checked(?string $percent, array $items): array
    {
        $violations = new Violations;
        $adjustment = $violations->collect('percent', static fn (): AdjustmentPercent => AdjustmentPercent::fromInput($percent));

        if ($items === []) {
            $violations->add(new Violation('ADJUSTMENT_EMPTY', 'Nenhum procedimento com preço nesta tabela para reajustar.', 'items'));
        }

        if (count($items) > self::MAX_ITEMS) {
            $violations->add(new Violation('ADJUSTMENT_TOO_MANY_ITEMS', 'Um reajuste pode ter no máximo 2.000 procedimentos.', 'items'));
        }

        $lines = [];
        $seen = [];

        foreach ($items as $index => $item) {
            $field = "items.{$index}";
            $id = $violations->collect("{$field}.procedure_id", static fn (): Uuid => new Uuid($item->procedureId ?? ''));
            $before = $violations->collect("{$field}.before_cents", static fn (): Price => new Price($item->beforeCents ?? -1));
            $after = $violations->collect("{$field}.after_cents", static fn (): Price => new Price($item->afterCents ?? -1));

            if ($id instanceof Uuid && isset($seen[$id->value])) {
                $violations->add(new Violation('ADJUSTMENT_ITEM_DUPLICATED', 'Este procedimento aparece mais de uma vez no reajuste.', "{$field}.procedure_id"));
            }

            if ($id instanceof Uuid && $before instanceof Price && $after instanceof Price) {
                $seen[$id->value] = true;
                $lines[] = [$id, $before->cents(), $after];
            }
        }

        $violations->throwIfAny();

        /** @var AdjustmentPercent $adjustment */
        return [$adjustment, $lines];
    }
}
