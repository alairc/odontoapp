<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Patients;

use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ReportPatients;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Reporting\Domain\ReportPeriod;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The birthdays of the period (RN-REL-021, D-090): every active patient with a
 * birth date, with or without a plan, never the CPF (RN-REL-011). A name is
 * null when its record is gone.
 *
 * @phpstan-import-type PageMeta from ReportPage
 *
 * @phpstan-type BirthdayData array{patient: array{id: string, name: string}, birthday_on: string, turns: int, mobile: string|null, insurance: array{id: string, name: string|null}|null, reference_dentist: array{id: string, name: string|null}|null, minor: bool, guardian_name: string|null}
 */
#[RequiresPermission(Permissions::REPORTS_VIEW)]
final readonly class ReportBirthdays
{
    /** The filter for the patients without insurance (RN-PAC-008). */
    public const string PARTICULAR = 'particular';

    public function __construct(
        private Authorizer $authorizer,
        private ReportPatients $patients,
        private ClinicProfessionals $professionals,
        private PriceTables $tables,
        private Clock $clock,
    ) {}

    /**
     * @return array{data: list<BirthdayData>, totals: array{patients: int}, meta: PageMeta}
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED with every broken filter
     */
    public function handle(Actor $actor, PatientReportFilters $filters): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_VIEW));

        $violations = new Violations;
        $period = $violations->collectAll(fn (): ReportPeriod => ReportPeriod::fromInput($filters->from ?? '', $filters->to ?? '', $this->clock->timeZone()));
        $dentist = $violations->collect('professional_id', static fn (): ?Uuid => $filters->professionalId === null ? null : new Uuid($filters->professionalId));
        $particular = $filters->insurance === self::PARTICULAR;
        $table = $violations->collect('insurance', static fn (): ?Uuid => $filters->insurance === null || $particular ? null : new Uuid($filters->insurance));
        $page = $violations->collect('page', static fn (): ReportPage => new ReportPage($filters->page));
        $violations->throwIfAny();

        /** @var ReportPeriod $period */
        /** @var ReportPage $page */
        $found = $this->patients->birthdays($period->firstDay(), $period->lastDay(), $this->clock->today(), $dentist, $table, $particular, ReportPage::SIZE, $page->offset);
        $dentists = $this->professionals->names(self::ids(array_column($found['rows'], 'reference_dentist_id')));
        $tables = [];

        foreach (self::ids(array_column($found['rows'], 'price_table_id')) as $id) {
            $tables[$id->value] = $this->tables->table($id)['name'] ?? null;
        }

        $named = static fn (?string $id, array $names): ?array => $id === null ? null : ['id' => $id, 'name' => $names[$id] ?? null];

        return [
            'data' => array_map(static fn (array $row): array => [
                'patient' => ['id' => $row['patient_id'], 'name' => $row['name']],
                'birthday_on' => $row['birthday_on'],
                'turns' => $row['turns'],
                'mobile' => $row['mobile'],
                'insurance' => $named($row['price_table_id'], $tables),
                'reference_dentist' => $named($row['reference_dentist_id'], $dentists),
                'minor' => $row['minor'],
                'guardian_name' => $row['guardian_name'],
            ], $found['rows']),
            'totals' => ['patients' => $found['total']],
            'meta' => $page->meta($found['total']),
        ];
    }

    /**
     * @param  array<int, string|null>  $ids
     * @return list<Uuid>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_map(
            static fn (string $id): Uuid => new Uuid($id),
            array_unique(array_filter($ids, static fn (?string $id): bool => $id !== null)),
        ));
    }
}
