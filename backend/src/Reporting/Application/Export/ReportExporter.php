<?php

declare(strict_types=1);

namespace OdontoApp\Reporting\Application\Export;

use OdontoApp\Clinics\Contracts\Documents\ClinicDocumentHeaders;
use OdontoApp\IdentityAccess\Contracts\Authorization\Actor;
use OdontoApp\IdentityAccess\Contracts\Members\ClinicProfessionals;
use OdontoApp\Reporting\Application\Export\Port\ReportSheets;
use OdontoApp\Reporting\Domain\ReportFormat;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\Letterhead;
use OdontoApp\Shared\Application\Transaction\TransactionManager;
use OdontoApp\Shared\Domain\Document\DocumentText;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Time\Clock;

/**
 * Turns a report into its file (RN-REL-010): a PDF, always A4, with the
 * clinic's header, who generated it, when and the filters, or a CSV. The
 * reading and its audit are in the same transaction as the file: a PDF that
 * fails is no report generated (RN-REL-025).
 */
final readonly class ReportExporter
{
    public function __construct(
        private TransactionManager $transactions,
        private ClinicDocumentHeaders $headers,
        private ClinicProfessionals $members,
        private ReportSheets $sheets,
        private DocumentRenderer $renderer,
        private Clock $clock,
    ) {}

    /**
     * @param  callable(): ReportTable  $read  reads the report and records its generation
     *
     * @throws DomainException what the reading throws, FILE_STORAGE_UNAVAILABLE or DOCUMENT_RENDERER_UNAVAILABLE
     */
    public function export(Actor $actor, ReportFormat $format, PageOrientation $orientation, callable $read): ExportedReport
    {
        return $this->transactions->transactional(function () use ($actor, $format, $orientation, $read): ExportedReport {
            $table = $read();
            $name = $table->report->fileName().'-'.$this->clock->today()->format('Y-m-d');

            return $format === ReportFormat::Csv
                ? new ExportedReport(ReportCsv::of($table), "{$name}.csv", true)
                : new ExportedReport($this->renderer->render($this->sheets->report($this->sheet($actor, $table)), PaperSize::A4, $orientation), "{$name}.pdf", false);
        });
    }

    private function sheet(Actor $actor, ReportTable $table): ReportSheet
    {
        $header = $this->headers->header($actor->clinicId);

        return new ReportSheet(
            new Letterhead($header->tradeName, $header->address->line(), $header->commercialPhone, $this->headers->logo($actor->clinicId)?->dataUri()),
            $table->report->title(),
            $this->members->names([$actor->userId])[$actor->userId->value] ?? '',
            $this->clock->now()->setTimezone($this->clock->timeZone())->format('d/m/Y \à\s H:i'),
            $table->filters,
            array_map(static fn (ReportColumn $column): array => [
                'label' => $column->label,
                'numeric' => $column->kind === ColumnKind::Money || $column->kind === ColumnKind::Number,
                'whole' => $column->kind === ColumnKind::Code || $column->kind === ColumnKind::Date,
            ], $table->columns),
            array_map(static fn (ReportLine $line): array => [
                'cells' => array_map(
                    static fn (ReportColumn $column, string|int|null $cell): string => self::cell($column->kind, $cell),
                    $table->columns,
                    $line->cells,
                ),
                'detail' => $line->detail,
                'subtotal' => $line->subtotal,
            ], $table->lines),
            $table->totals,
            $table->summaries,
            $table->note,
        );
    }

    private static function cell(ColumnKind $kind, string|int|null $value): string
    {
        return match (true) {
            $value === null, $value === '' => '—',
            $kind === ColumnKind::Date => DocumentText::date((string) $value),
            $kind === ColumnKind::Money => DocumentText::brl((int) $value),
            default => (string) $value,
        };
    }
}
