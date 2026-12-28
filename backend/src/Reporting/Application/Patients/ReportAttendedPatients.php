<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Patients;

use DateTimeImmutable;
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
use OdontoApp\Scheduling\Contracts\PatientVisits;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\ErrorKind;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;
use OdontoApp\TreatmentPlans\Contracts\PerformedItems;
use OdontoApp\TreatmentPlans\Contracts\Permissions as PlansPermissions;

/**
 * The patients attended in the period (RN-REL-023, D-049): one line per
 * patient and professional, with what that professional performed of the plans
 * in the same period. The items are null for who lacks plans.view (RN-PLA-005)
 * and empty when nothing was performed.
 *
 * @phpstan-import-type PageMeta from ReportPage
 *
 * @phpstan-type AttendedItem array{plan_id: string, plan_number: string, description: string, units: int}
 * @phpstan-type AttendedData array{patient: array{id: string, name: string|null}, mobile: string|null, professional: array{id: string, name: string|null}, appointments: int, last_attended_on: string, items: list<AttendedItem>|null}
 */
#[RequiresPermission(Permissions::REPORTS_VIEW)]
final readonly class ReportAttendedPatients
{
    public const int MAX_MONTHS = 12;

    public function __construct(
        private Authorizer $authorizer,
        private PatientVisits $visits,
        private PerformedItems $performed,
        private ReportPatients $patients,
        private ClinicProfessionals $professionals,
        private ReportLog $log,
        private Clock $clock,
    ) {}

    /**
     * @return array{data: list<AttendedData>, totals: array{lines: int, patients: int, appointments: int}, meta: PageMeta}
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

        $professional = $input->id($filters->professionalId, 'professional_id');
        $page = $input->page($filters->page, $filters->generation);
        $input->throwIfAny();

        /** @var array{from: string, to: string} $period */
        $timeZone = $this->clock->timeZone();
        $lines = $this->visits->attended(new DateTimeImmutable($period['from'], $timeZone), new DateTimeImmutable($period['to'], $timeZone), $professional);
        $generation = $this->log->screen($actor, ReportKey::AttendedPatients, [...$period, 'professional_id' => $professional?->value], count($lines), $page->generation);
        $shown = array_slice($lines, $page->offset(), ReportPage::PER_PAGE);
        $patientIds = array_map(static fn (array $line): Uuid => new Uuid($line['patient_id']), $shown);
        $contacts = $this->patients->contacts($patientIds);
        $names = $this->professionals->names(array_map(static fn (array $line): Uuid => new Uuid($line['professional_id']), $shown));
        $items = $this->maySeePlans($actor) ? $this->items($period['from'], $period['to'], $patientIds) : null;

        return [
            'data' => array_map(static fn (array $line): array => [
                'patient' => ['id' => $line['patient_id'], 'name' => $contacts[$line['patient_id']]['name'] ?? null],
                'mobile' => $contacts[$line['patient_id']]['mobile'] ?? null,
                'professional' => ['id' => $line['professional_id'], 'name' => $names[$line['professional_id']] ?? null],
                'appointments' => $line['appointments'],
                'last_attended_on' => $line['last_attended_at']->setTimezone($timeZone)->format('Y-m-d'),
                'items' => $items === null ? null : $items[$line['patient_id']][$line['professional_id']] ?? [],
            ], $shown),
            'totals' => [
                'lines' => count($lines),
                'patients' => count(array_unique(array_column($lines, 'patient_id'))),
                'appointments' => array_sum(array_column($lines, 'appointments')),
            ],
            'meta' => $page->meta(count($lines), $generation),
        ];
    }

    /**
     * @param  list<Uuid>  $patientIds
     * @return array<string, array<string, list<AttendedItem>>> by patient and professional
     */
    private function items(string $from, string $to, array $patientIds): array
    {
        $items = [];

        foreach ($this->performed->between($from, $to, $patientIds) as $item) {
            $items[$item['patient_id']][$item['professional_id']][] = [
                'plan_id' => $item['plan_id'],
                'plan_number' => $item['plan_number'],
                'description' => $item['description'],
                'units' => $item['units'],
            ];
        }

        return $items;
    }

    private function maySeePlans(Actor $actor): bool
    {
        try {
            $this->authorizer->check($actor, new Permission(PlansPermissions::PLANS_VIEW));
        } catch (DomainException $error) {
            if ($error->kind === ErrorKind::NotAllowed) {
                return false;
            }

            throw $error;
        }

        return true;
    }
}
