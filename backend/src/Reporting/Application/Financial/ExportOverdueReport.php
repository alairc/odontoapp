<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Financial;

use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Authorization\Authorizer;
use OdontoApp\IdentityAccess\Contracts\Authorization\Permission;
use OdontoApp\Reporting\Application\Authorization\FinancialScope;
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
use OdontoApp\Shared\Domain\Document\DocumentText;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * The overdue report as a file (RN-REL-010, RN-REL-020): the lines, the access
 * and the audit are the screen's, whole. In the PDF each plan brings its
 * installments under it and each patient closes with the subtotal; in the CSV
 * the installments are the last column.
 *
 * @phpstan-import-type OverdueLine from ViewOverdueReport
 */
#[RequiresPermission(Permissions::REPORTS_FINANCIAL)]
final readonly class ExportOverdueReport
{
    public function __construct(
        private Authorizer $authorizer,
        private ViewOverdueReport $report,
        private ReportExporter $exporter,
        private ReportTexts $texts,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, VALIDATION_FAILED, REPORT_TOO_LARGE, FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function handle(Actor $actor, OverdueFilters $filters, PageOrientation $orientation): ExportedReport
    {
        // At least their own numbers; the report narrows or refuses the ones asked for.
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL), new FinancialScope($actor->userId));

        return $this->exporter->export($actor, $filters->format, $orientation, fn (): ReportTable => $this->table($actor, $filters));
    }

    private function table(Actor $actor, OverdueFilters $filters): ReportTable
    {
        $report = $this->report->handle($actor, $filters);
        $lines = [];

        foreach ($report['data'] as $index => $line) {
            $last = ($report['data'][$index + 1]['patient']['id'] ?? null) !== $line['patient']['id'];
            $lines[] = self::line($line, $last);
        }

        return new ReportTable(
            ReportKey::Overdue,
            [
                'Responsável' => $this->texts->professional($report['responsible_id'], 'Clínica inteira'),
                'Tabela' => $this->texts->priceTable($filters->priceTableId, 'Todas'),
                'Vencimento' => ReportTexts::period($filters->from, $filters->to) ?? 'Qualquer data',
            ],
            [
                new ReportColumn('Paciente'),
                new ReportColumn('CPF', ColumnKind::Code),
                new ReportColumn('Celular', ColumnKind::Code),
                new ReportColumn('Plano', ColumnKind::Code),
                new ReportColumn('Responsável'),
                new ReportColumn('Tabela'),
                new ReportColumn('Dias de atraso', ColumnKind::Number),
                new ReportColumn('Vencido', ColumnKind::Money),
            ],
            $lines,
            [
                'Total em atraso' => DocumentText::brl($report['totals']['cents']),
                'Parcelas' => (string) $report['totals']['installments'],
                'Planos' => (string) $report['totals']['plans'],
                'Pacientes' => (string) $report['totals']['patients'],
            ],
            detailLabel: 'Parcelas em atraso',
        );
    }

    /**
     * @param  OverdueLine  $line
     */
    private static function line(array $line, bool $lastOfPatient): ReportLine
    {
        $installments = array_map(static fn (array $installment): string => "Parcela {$installment['number']}, venceu em "
            .DocumentText::date($installment['due_date']).' ('.ReportTexts::count($installment['days_overdue'], 'dia', 'dias').'): '
            .DocumentText::brl($installment['balance_cents']).', '.ReportTexts::paymentMethod($installment['payment_method']), $line['installments']);

        return new ReportLine(
            [
                $line['patient']['name'],
                $line['patient']['masked_cpf'],
                ReportTexts::mobile($line['patient']['mobile']),
                $line['plan']['number'],
                $line['responsible']['name'] ?? ReportTexts::NO_PROFESSIONAL,
                $line['price_table']['name'],
                $line['days_overdue'],
                $line['overdue_cents'],
            ],
            implode(' | ', $installments),
            $lastOfPatient ? 'Total de '.($line['patient']['name'] ?? 'paciente').': '.DocumentText::brl($line['patient']['overdue_cents']) : null,
        );
    }
}
