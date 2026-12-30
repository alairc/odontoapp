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
use OdontoApp\Reporting\Domain\ReportKey;
use OdontoApp\Shared\Application\Authorization\RequiresPermission;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The patients attended as a file (RN-REL-010, RN-REL-023): the lines, the
 * access and the audit are the screen's, whole. The items performed go under
 * each line in the PDF and in the last column of the CSV, and in neither for
 * who lacks plans.view.
 */
#[RequiresPermission(Permissions::REPORTS_VIEW)]
final readonly class ExportAttendedPatients
{
    public function __construct(
        private Authorizer $authorizer,
        private ReportAttendedPatients $report,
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

        /* The same for every line: it depends only on who asks. */
        $withItems = ($report['data'][0]['items'] ?? null) !== null;

        return new ReportTable(
            ReportKey::AttendedPatients,
            [
                'Atendimento' => (string) ReportTexts::period($filters->from, $filters->to),
                'Profissional' => $this->texts->professional($filters->professionalId, 'Todos'),
            ],
            [
                new ReportColumn('Paciente'),
                new ReportColumn('Celular', ColumnKind::Code),
                new ReportColumn('Profissional'),
                new ReportColumn('Atendimentos', ColumnKind::Number),
                new ReportColumn('Último atendimento', ColumnKind::Date),
            ],
            array_map(static fn (array $line): ReportLine => new ReportLine(
                [
                    $line['patient']['name'],
                    ReportTexts::mobile($line['mobile']),
                    $line['professional']['name'] ?? ReportTexts::NO_PROFESSIONAL,
                    $line['appointments'],
                    $line['last_attended_on'],
                ],
                ($line['items'] ?? []) === [] ? null : implode(' | ', array_map(
                    static fn (array $item): string => "{$item['units']} × {$item['description']} (plano {$item['plan_number']})",
                    $line['items'],
                )),
            ), $report['data']),
            [
                'Pacientes' => (string) $report['totals']['patients'],
                'Atendimentos' => (string) $report['totals']['appointments'],
            ],
            detailLabel: $withItems ? 'Itens realizados' : null,
        );
    }
}
