<?php

declare(strict_types=1);

namespace Tests\Support\Catalog;

use OdontoApp\Catalog\Domain\Groups\ProcedureGroup;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\Prices\PriceRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Domain\ValueObject\Price;
use OdontoApp\Catalog\Domain\ValueObject\ProcedureCode;
use OdontoApp\Catalog\Domain\ValueObject\TussCode;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use Tests\Support\Tenancy\InTenant;

/** Catalog rows stored straight through the repositories, for fixtures (saved once: version 1). */
final class CatalogInput
{
    public static function group(Uuid $clinicId, string $name): Uuid
    {
        $group = ProcedureGroup::create(Uuid::generate(app(Clock::class)), $clinicId, CatalogName::group($name));
        InTenant::run($clinicId, static fn () => app(ProcedureGroupRepository::class)->save($group));

        return $group->id();
    }

    public static function procedure(Uuid $clinicId, Uuid $groupId, string $name, ?string $code = null, ?string $tuss = null, bool $active = true): Uuid
    {
        $procedure = Procedure::create(Uuid::generate(app(Clock::class)), $clinicId, $groupId, CatalogName::procedure($name), ProcedureCode::fromInput($code), TussCode::fromInput($tuss));

        if (! $active) {
            $procedure->change(0, $groupId, $procedure->name(), $procedure->code(), $procedure->tuss(), false);
        }

        InTenant::run($clinicId, static fn () => app(ProcedureRepository::class)->save($procedure));

        return $procedure->id();
    }

    public static function price(Uuid $clinicId, Uuid $tableId, Uuid $procedureId, ?int $cents): void
    {
        InTenant::run($clinicId, static fn () => app(PriceRepository::class)->set(
            app(PriceTableRepository::class)->get($tableId),
            $procedureId,
            $cents === null ? null : new Price($cents),
        ));
    }

    public static function particular(Uuid $clinicId): Uuid
    {
        $table = PriceTable::particular(Uuid::generate(app(Clock::class)), $clinicId);
        InTenant::run($clinicId, static fn () => app(PriceTableRepository::class)->save($table));

        return $table->id();
    }

    public static function insuranceTable(Uuid $clinicId, string $name): Uuid
    {
        $table = PriceTable::insurance(Uuid::generate(app(Clock::class)), $clinicId, CatalogName::priceTable($name));
        InTenant::run($clinicId, static fn () => app(PriceTableRepository::class)->save($table));

        return $table->id();
    }
}
