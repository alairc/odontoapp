<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Patients;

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
use OdontoApp\Reporting\Domain\DashboardDates;
use OdontoApp\Scheduling\Contracts\PatientVisits;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * The patients to call back (RN-REL-022, B-06): last attended N calendar
 * months ago or more, without an active appointment ahead, the most recent
 * first. The dashboard counts the same patients, with N = 6 (RN-REL-001).
 *
 * @phpstan-import-type PageMeta from ReportPage
 *
 * @phpstan-type ReturnData array{patient: array{id: string, name: string|null}, mobile: string|null, professional: array{id: string, name: string|null}, last_attended_on: string}
 */
#[RequiresPermission(Permissions::REPORTS_VIEW)]
final readonly class ReportPatientsToReturn
{
    public const int MAX_MONTHS = 24;

    public function __construct(
        private Authorizer $authorizer,
        private PatientVisits $visits,
        private ReportPatients $patients,
        private ClinicProfessionals $professionals,
        private ReportLog $log,
        private Clock $clock,
    ) {}

    /**
     * @return array{data: list<ReturnData>, totals: array{patients: int}, meta: PageMeta}
     *
     * @throws DomainException FORBIDDEN or VALIDATION_FAILED with every broken filter
     */
    public function handle(Actor $actor, PatientReportFilters $filters): array
    {
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_VIEW));

        $input = new ReportInput;
        $months = $filters->months ?? DashboardDates::RETURN_MONTHS;

        if ($months < 1 || $months > self::MAX_MONTHS) {
            $input->add('RETURN_MONTHS_INVALID', 'Escolha de 1 a 24 meses.', 'months');
        }

        $professional = $input->id($filters->professionalId, 'professional_id');
        $page = $input->page($filters->page, $filters->generation);
        $input->throwIfAny();

        $lines = $this->visits->toReturn(CalendarMonths::shift($this->clock->today(), -$months), $this->clock->now(), $professional);
        $generation = $this->log->screen($actor, ReportKey::PatientsToReturn, ['months' => $months, 'professional_id' => $professional?->value], count($lines), $page->generation);
        $shown = array_slice($lines, $page->offset(), ReportPage::PER_PAGE);
        $contacts = $this->patients->contacts(array_map(static fn (array $line): Uuid => new Uuid($line['patient_id']), $shown));
        $names = $this->professionals->names(array_map(static fn (array $line): Uuid => new Uuid($line['professional_id']), $shown));
        $timeZone = $this->clock->timeZone();

        return [
            'data' => array_map(static fn (array $line): array => [
                'patient' => ['id' => $line['patient_id'], 'name' => $contacts[$line['patient_id']]['name'] ?? null],
                'mobile' => $contacts[$line['patient_id']]['mobile'] ?? null,
                'professional' => ['id' => $line['professional_id'], 'name' => $names[$line['professional_id']] ?? null],
                'last_attended_on' => $line['last_attended_at']->setTimezone($timeZone)->format('Y-m-d'),
            ], $shown),
            'totals' => ['patients' => count($lines)],
            'meta' => $page->meta(count($lines), $generation),
        ];
    }
}
