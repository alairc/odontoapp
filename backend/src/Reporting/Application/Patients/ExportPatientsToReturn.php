<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Patients;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Reporting\Application\Export\ColumnKind;
use OdontoApp\Reporting\Application\Export\ExportedReport;
use OdontoApp\Reporting\Application\Export\ReportColumn;
use OdontoApp\Reporting\Application\Export\ReportExporter;
use OdontoApp\Reporting\Application\Export\ReportLine;
use OdontoApp\Reporting\Application\Export\ReportTable;
use OdontoApp\Reporting\Application\Export\ReportTexts;
use OdontoApp\Reporting\Contracts\Permissions;
use OdontoApp\Reporting\Domain\DashboardDates;
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Error\DomainException;

/** The patients to call back as a file (RN-REL-010, RN-REL-022): the lines, the access and the audit are the screen's, whole. */
#[RequiresPermission(Permissions::REPORTS_VIEW)]
final readonly class ExportPatientsToReturn
{
    public function __construct(
        private Authorizer $authorizer,
        private ReportPatientsToReturn $report,
        private ReportExporter $exporter,
        private ReportTexts $texts,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, VALIDATION_FAILED, REPORT_TOO_LARGE, FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function handle(Actor $actor, PatientReportFilters $filters, PageOrientation $orientation): ExportedReport
    {
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_VIEW));

        return $this->exporter->export($actor, $filters->format, $orientation, fn (): ReportTable => $this->table($actor, $filters));
    }

    private function table(Actor $actor, PatientReportFilters $filters): ReportTable
    {
        $report = $this->report->handle($actor, $filters);

        return new ReportTable(
            ReportKey::PatientsToReturn,
            [
                'Último atendimento' => 'há '.ReportTexts::count($filters->months ?? DashboardDates::RETURN_MONTHS, 'mês', 'meses').' ou mais, sem nada marcado',
                'Profissional' => $this->texts->professional($filters->professionalId, 'Todos'),
            ],
            [
                new ReportColumn('Paciente'),
                new ReportColumn('Celular', ColumnKind::Code),
                new ReportColumn('Profissional'),
                new ReportColumn('Último atendimento', ColumnKind::Date),
            ],
            array_map(static fn (array $line): ReportLine => new ReportLine([
                $line['patient']['name'],
                ReportTexts::mobile($line['mobile']),
                $line['professional']['name'] ?? ReportTexts::NO_PROFESSIONAL,
                $line['last_attended_on'],
            ]), $report['data']),
            ['Pacientes' => (string) $report['totals']['patients']],
        );
    }
}
