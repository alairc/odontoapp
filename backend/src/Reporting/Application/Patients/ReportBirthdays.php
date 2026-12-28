<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Patients;

use OdontoApp\Catalog\Contracts\PriceTables;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Patients\Contracts\ReportPatients;
use OdontoApp\Reporting\Application\Reports\ReportInput;
use OdontoApp\Reporting\Application\Reports\ReportKey;
use OdontoApp\Reporting\Application\Reports\ReportLog;
use OdontoApp\Reporting\Application\Reports\ReportPage;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Reporting\Domain\CalendarMonths;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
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

    /** The period goes up to a year, so that each birthday comes once. */
    public const int MAX_MONTHS = 12;

    public function __construct(
        private Authorizer $authorizer,
        private ReportPatients $patients,
        private ClinicProfessionals $professionals,
        private PriceTables $tables,
        private ReportLog $log,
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

        $input = new ReportInput;
        $period = $input->period($filters->from, $filters->to, true);

        if ($period['from'] !== null && $period['to'] !== null && ! CalendarMonths::hold($period['from'], $period['to'], self::MAX_MONTHS)) {
            $input->add('PERIOD_TOO_LONG', 'O período pode ter no máximo 12 meses.', 'to');
        }

        $dentist = $input->id($filters->professionalId, 'professional_id');
        $particular = $filters->insurance === self::PARTICULAR;
        $table = $particular ? null : $input->id($filters->insurance, 'insurance');
        $page = $input->page($filters->page, $filters->generation);
        $input->throwIfAny();

        /** @var array{from: string, to: string} $period */
        $found = $this->patients->birthdays($period['from'], $period['to'], $this->clock->today(), $dentist, $table, $particular, ReportPage::PER_PAGE, $page->offset());
        $generation = $this->log->screen($actor, ReportKey::Birthdays, [
            ...$period,
            'professional_id' => $dentist?->value,
            'insurance' => $particular ? self::PARTICULAR : $table?->value,
        ], $found['total'], $page->generation);
        $dentists = $this->professionals->names(self::ids(array_column($found['rows'], 'reference_dentist_id')));
        $tables = $this->tables->names(self::ids(array_column($found['rows'], 'price_table_id')));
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
            'meta' => $page->meta($found['total'], $generation),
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
