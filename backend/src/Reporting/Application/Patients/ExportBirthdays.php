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

/** The birthdays as a file (RN-REL-010, RN-REL-021): the lines, the access and the audit are the screen's, whole. */
#[RequiresPermission(Permissions::REPORTS_VIEW)]
final readonly class ExportBirthdays
{
    public function __construct(
        private Authorizer $authorizer,
        private ReportBirthdays $report,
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
            ReportKey::Birthdays,
            [
                'Aniversário' => (string) ReportTexts::period($filters->from, $filters->to),
                'Dentista de referência' => $this->texts->professional($filters->professionalId, 'Todos'),
                'Convênio' => $filters->insurance === ReportBirthdays::PARTICULAR ? 'Particular' : $this->texts->priceTable($filters->insurance, 'Todos'),
            ],
            [
                new ReportColumn('Aniversário', ColumnKind::Date),
                new ReportColumn('Paciente'),
                new ReportColumn('Completa', ColumnKind::Number),
                new ReportColumn('Celular', ColumnKind::Code),
                new ReportColumn('Convênio'),
                new ReportColumn('Dentista de referência'),
                new ReportColumn('Responsável legal'),
            ],
            array_map(static fn (array $line): ReportLine => new ReportLine([
                $line['birthday_on'],
                $line['patient']['name'],
                $line['turns'],
                ReportTexts::mobile($line['mobile']),
                $line['insurance'] === null ? 'Particular' : $line['insurance']['name'],
                $line['reference_dentist']['name'] ?? null,
                $line['guardian_name'],
            ]), $report['data']),
            ['Aniversariantes' => (string) $report['totals']['patients']],
        );
    }
}
