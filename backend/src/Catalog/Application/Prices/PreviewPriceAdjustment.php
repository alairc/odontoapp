<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application\Prices;

use OdontoApp\Catalog\Application\CatalogRules;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\Prices\PricedProcedure;
use OdontoApp\Catalog\Domain\Prices\PriceRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\ValueObject\AdjustmentPercent;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The preview of a price adjustment, computed on the server and saving
 * nothing (RN-CAT-018): one table, the procedures with a price there, of a
 * group or chosen one by one; the inactive ones only when asked or chosen.
 * Each line shows before and after; the user may change any "after" before
 * confirming (ApplyPriceAdjustment).
 *
 * @phpstan-type AdjustmentLine array{procedure_id: string, name: string, active: bool, before_cents: int, after_cents: int}
 */
#[RequiresPermission(CatalogRules::MANAGE)]
final readonly class PreviewPriceAdjustment
{
    public function __construct(
        private Authorizer $authorizer,
        private PriceTableRepository $tables,
        private ProcedureGroupRepository $groups,
        private PriceRepository $prices,
    ) {}

    /**
     * @param  list<string>  $procedureIds  chosen one by one; empty: the group, or the whole table
     * @return array{table_id: string, percent: string, items: list<AdjustmentLine>}
     *
     * @throws DomainException FORBIDDEN, PRICE_TABLE_NOT_FOUND, VALIDATION_FAILED or ADJUSTMENT_EMPTY
     */
    public function handle(Actor $actor, Uuid $tableId, ?string $percent, ?string $groupId, array $procedureIds, bool $withInactive): array
    {
        $this->authorizer->check($actor, new Permission(CatalogRules::MANAGE));
        $table = $this->tables->get($tableId);

        $violations = new Violations;
        $adjustment = $violations->collect('percent', static fn (): AdjustmentPercent => AdjustmentPercent::fromInput($percent));
        $group = $groupId === null || $groupId === '' ? null : $violations->collect('group_id', fn (): Uuid => $this->groupOf($groupId));
        $chosen = [];

        foreach ($procedureIds as $index => $id) {
            $chosen[] = $violations->collect("procedure_ids.{$index}", static fn (): Uuid => new Uuid($id));
        }

        $violations->throwIfAny();

        /** @var AdjustmentPercent $adjustment */
        $chosen = array_values(array_filter($chosen, static fn (?Uuid $id): bool => $id instanceof Uuid));
        $lines = array_map(static fn (PricedProcedure $priced): array => [
            'procedure_id' => $priced->procedureId->value,
            'name' => $priced->name,
            'active' => $priced->active,
            'before_cents' => $priced->price->cents(),
            'after_cents' => $adjustment->apply($priced->price)->cents(),
        ], $this->prices->priced($table->id(), $group, $chosen, $withInactive || $chosen !== []));

        if ($lines === []) {
            throw DomainException::businessRule('ADJUSTMENT_EMPTY', 'Nenhum procedimento com preço nesta tabela para reajustar.');
        }

        return ['table_id' => $table->id()->value, 'percent' => $adjustment->value(), 'items' => $lines];
    }

    /** @throws DomainException VALIDATION_FAILED (PROCEDURE_GROUP_NOT_FOUND) */
    private function groupOf(string $groupId): Uuid
    {
        try {
            return $this->groups->get(new Uuid($groupId))->id();
        } catch (DomainException) {
            throw DomainException::businessRule('VALIDATION_FAILED', 'Há dados inválidos. Corrija os campos indicados.', new Violation('PROCEDURE_GROUP_NOT_FOUND', 'Grupo de procedimentos não encontrado.'));
        }
    }
}
