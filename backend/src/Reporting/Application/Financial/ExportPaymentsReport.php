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
 * The report of payments as a file (RN-REL-010, RN-REL-024): the lines, the
 * access and the audit are the screen's, whole. The sums by method and by
 * responsible and what was given back are in the PDF; the CSV has only the
 * payments, to be summed without counting twice.
 */
#[RequiresPermission(Permissions::REPORTS_FINANCIAL)]
final readonly class ExportPaymentsReport
{
    public function __construct(
        private Authorizer $authorizer,
        private ViewPaymentsReport $report,
        private ReportExporter $exporter,
        private ReportTexts $texts,
    ) {}

    /**
     * @throws DomainException FORBIDDEN, VALIDATION_FAILED, REPORT_TOO_LARGE, FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function handle(Actor $actor, PaymentsFilters $filters, PageOrientation $orientation): ExportedReport
    {
        // At least their own numbers; the report narrows or refuses the ones asked for.
        $this->authorizer->check($actor, new Permission(Permissions::REPORTS_FINANCIAL), new FinancialScope($actor->userId));

        return $this->exporter->export($actor, $filters->format, $orientation, fn (): ReportTable => $this->table($actor, $filters));
    }

    private function table(Actor $actor, PaymentsFilters $filters): ReportTable
    {
        $report = $this->report->handle($actor, $filters);
        $sum = static fn (int $payments, int $cents): string => DocumentText::brl($cents).' ('.ReportTexts::count($payments, 'pagamento', 'pagamentos').')';
        $byMethod = [];
        $byResponsible = [];

        foreach ($report['by_method'] as $method) {
            $byMethod[] = ['label' => ReportTexts::paymentMethod($method['payment_method']), 'value' => $sum($method['payments'], $method['cents'])];
        }

        foreach ($report['by_responsible'] as $responsible) {
            $byResponsible[] = ['label' => $responsible['responsible']['name'] ?? ReportTexts::NO_PROFESSIONAL, 'value' => $sum($responsible['payments'], $responsible['cents'])];
        }

        return new ReportTable(
            ReportKey::Payments,
            [
                'Pagamento' => (string) ReportTexts::period($filters->from, $filters->to),
                'Forma' => $filters->paymentMethod === null ? 'Todas' : ReportTexts::paymentMethod($filters->paymentMethod),
                'Responsável' => $this->texts->professional($report['responsible_id'], 'Clínica inteira'),
            ],
            [
                new ReportColumn('Data', ColumnKind::Date),
                new ReportColumn('Paciente'),
                new ReportColumn('Plano', ColumnKind::Code),
                new ReportColumn('Parcela', ColumnKind::Number),
                new ReportColumn('Forma'),
                new ReportColumn('Responsável'),
                new ReportColumn('Valor', ColumnKind::Money),
            ],
            array_map(static fn (array $line): ReportLine => new ReportLine([
                $line['paid_on'],
                $line['patient']['removed'] ? 'Paciente removido' : $line['patient']['name'],
                $line['plan']['number'],
                $line['installment_number'],
                ReportTexts::paymentMethod($line['payment_method']),
                $line['responsible']['name'] ?? ReportTexts::NO_PROFESSIONAL,
                $line['amount_cents'],
            ]), $report['data']),
            [
                'Total recebido' => DocumentText::brl($report['totals']['cents']),
                'Pagamentos' => (string) $report['totals']['payments'],
                'Devolvido no período' => DocumentText::brl($report['totals']['refunded_cents']),
            ],
            ['Por forma' => $byMethod, 'Por responsável' => $byResponsible],
            note: 'O devolvido não é descontado do recebido. Inclui pagamentos de planos cancelados depois; por isso pode ser maior que o total da lista de planos.',
        );
    }
}
