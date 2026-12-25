<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application;

use OdontoApp\Catalog\Contracts\Permissions;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Domain\ValueObject\ProcedureCode;
use OdontoApp\Catalog\Domain\ValueObject\TussCode;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the catalog checks before a change (RN-CAT-001, 002, 013), every
 * problem at once as VALIDATION_FAILED with the field (RN-GER-008). Every
 * change needs catalog.manage (RN-CAT-020).
 */
final readonly class CatalogRules
{
    public const string MANAGE = Permissions::CATALOG_MANAGE;

    public function __construct(
        private ProcedureGroupRepository $groups,
        private ProcedureRepository $procedures,
        private PriceTableRepository $tables,
    ) {}

    /**
     * A group name, unique in the clinic (RN-CAT-001).
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public function groupName(Uuid $groupId, ?string $name): CatalogName
    {
        $violations = new Violations;
        $groupName = $violations->collect('name', static fn (): CatalogName => CatalogName::group($name ?? ''));

        if ($groupName instanceof CatalogName && $this->groups->nameTaken($groupName->key(), $groupId)) {
            $violations->add(new Violation('PROCEDURE_GROUP_DUPLICATED', 'Já existe um grupo com este nome.', 'name'));
        }

        $violations->throwIfAny();

        /** @var CatalogName $groupName */
        return $groupName;
    }

    /**
     * A price table name, unique in the clinic (RN-CAT-013).
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public function priceTableName(Uuid $tableId, ?string $name): CatalogName
    {
        $violations = new Violations;
        $tableName = $violations->collect('name', static fn (): CatalogName => CatalogName::priceTable($name ?? ''));

        if ($tableName instanceof CatalogName && $this->tables->nameTaken($tableName->key(), $tableId)) {
            $violations->add(new Violation('PRICE_TABLE_DUPLICATED', 'Já existe uma tabela de preço com este nome.', 'name'));
        }

        $violations->throwIfAny();

        /** @var CatalogName $tableName */
        return $tableName;
    }

    /**
     * The fields of a procedure (RN-CAT-002): name and code unique in the
     * clinic, TUSS only digits, a group of the clinic.
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public function procedure(Uuid $procedureId, ProcedureInput $input): ProcedureFields
    {
        $violations = new Violations;
        $name = $violations->collect('name', static fn (): CatalogName => CatalogName::procedure($input->name ?? ''));

        if ($name instanceof CatalogName && $this->procedures->nameTaken($name->key(), $procedureId)) {
            $violations->add(self::nameTaken());
        }

        $code = $violations->collect('code', static fn (): ?ProcedureCode => ProcedureCode::fromInput($input->code));

        if ($code instanceof ProcedureCode && $this->procedures->codeTaken($code->key(), $procedureId)) {
            $violations->add(self::codeTaken());
        }

        $tuss = $violations->collect('tuss_code', static fn (): ?TussCode => TussCode::fromInput($input->tussCode));
        $groupId = $this->groupOf($input->groupId, $violations);

        $violations->throwIfAny();

        /** @var CatalogName $name */
        /** @var Uuid $groupId */
        return new ProcedureFields($groupId, $name, $code instanceof ProcedureCode ? $code : null, $tuss instanceof TussCode ? $tuss : null, $input->active);
    }

    public static function nameTaken(): Violation
    {
        return new Violation('PROCEDURE_NAME_TAKEN', 'Já existe um procedimento com este nome.', 'name');
    }

    public static function codeTaken(): Violation
    {
        return new Violation('PROCEDURE_CODE_TAKEN', 'Já existe um procedimento com este código.', 'code');
    }

    /** The group, which must be one of the clinic's; a missing one is a violation of group_id. */
    private function groupOf(?string $groupId, Violations $violations): ?Uuid
    {
        if ($groupId === null || $groupId === '') {
            $violations->add(new Violation('PROCEDURE_GROUP_REQUIRED', 'Escolha o grupo.', 'group_id'));

            return null;
        }

        try {
            return $this->groups->get(new Uuid($groupId))->id();
        } catch (DomainException) {
            $violations->add(new Violation('PROCEDURE_GROUP_NOT_FOUND', 'Grupo de procedimentos não encontrado.', 'group_id'));

            return null;
        }
    }
}
