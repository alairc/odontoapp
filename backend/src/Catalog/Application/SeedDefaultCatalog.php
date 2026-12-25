<?php

declare(strict_types=1);

namespace OdontoApp\Catalog\Application;

use OdontoApp\Catalog\Domain\DefaultCatalog;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroup;
use OdontoApp\Catalog\Domain\Groups\ProcedureGroupRepository;
use OdontoApp\Catalog\Domain\PriceTables\PriceTable;
use OdontoApp\Catalog\Domain\PriceTables\PriceTableRepository;
use OdontoApp\Catalog\Domain\Procedures\Procedure;
use OdontoApp\Catalog\Domain\Procedures\ProcedureRepository;
use OdontoApp\Catalog\Domain\ValueObject\CatalogName;
use OdontoApp\Catalog\Domain\ValueObject\TussCode;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;
use OdontoApp\Shared\Application\Messaging\IntegrationEventConsumer;
use OdontoApp\Shared\Application\Messaging\IntegrationMessage;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * On clinics.clinic_registered.v1, gives the new clinic the Particular price
 * table and the default groups and procedures, without prices (RN-CAT-011,
 * CA-CAT-001, D-086). The InboxGuard runs it once per event, in the event's
 * clinic; a clinic that already has a price table is left as it is.
 */
#[NoPermissionRequired(reason: 'Runs for the system when a clinic is registered, not on behalf of a user (RN-CAT-011).')]
final readonly class SeedDefaultCatalog implements IntegrationEventConsumer
{
    public function __construct(
        private PriceTableRepository $tables,
        private ProcedureGroupRepository $groups,
        private ProcedureRepository $procedures,
        private Clock $clock,
    ) {}

    public function handle(IntegrationMessage $message): void
    {
        if ($this->tables->all() !== []) {
            return;
        }

        $clinicId = $message->clinicId;
        $this->tables->save(PriceTable::particular(Uuid::generate($this->clock), $clinicId));
        $procedures = [];

        foreach (DefaultCatalog::groups() as $groupName => $items) {
            $group = ProcedureGroup::create(Uuid::generate($this->clock), $clinicId, CatalogName::group($groupName));
            $this->groups->save($group);

            foreach ($items as [$name, $tuss]) {
                $procedures[] = Procedure::create(Uuid::generate($this->clock), $clinicId, $group->id(), CatalogName::procedure($name), null, TussCode::fromInput($tuss));
            }
        }

        $this->procedures->addAll($procedures);
    }
}
