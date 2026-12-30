<?php

declare(strict_types=1);

use OdontoApp\Reporting\Application\Export\ColumnKind;
use OdontoApp\Reporting\Application\Export\ReportColumn;
use OdontoApp\Reporting\Application\Export\ReportCsv;
use OdontoApp\Reporting\Application\Export\ReportLine;
use OdontoApp\Reporting\Application\Export\ReportTable;
use OdontoApp\Reporting\Domain\ReportKey;

/* The CSV as the Brazilian Excel opens it (RN-REL-012). */

mutates(ReportCsv::class);

$csv = static fn (array $columns, array $lines, ?string $detail = null): string => ReportCsv::of(new ReportTable(ReportKey::Payments, [], $columns, $lines, [], detailLabel: $detail));

test('RN-REL-012: UTF-8 with BOM, ";" between cells, dd/mm/aaaa and the comma in the cents', function () use ($csv): void {
    $text = $csv(
        [new ReportColumn('Data', ColumnKind::Date), new ReportColumn('Paciente'), new ReportColumn('Parcela', ColumnKind::Number), new ReportColumn('Valor', ColumnKind::Money)],
        [
            new ReportLine(['2026-12-01', 'João Conceição', 2, 123456]),
            new ReportLine(['2026-12-02', null, 0, 5]),
            new ReportLine([null, 'Ana', null, -1050]),
            new ReportLine(['2026-12-03', 'Bia', 1, 0]),
        ],
    );

    expect($text)->toBe("\xEF\xBB\xBFData;Paciente;Parcela;Valor\r\n01/12/2026;João Conceição;2;1234,56\r\n02/12/2026;;0;0,05\r\n;Ana;;-10,50\r\n03/12/2026;Bia;1;0,00\r\n");
});

test('RN-REL-012: a text a spreadsheet would run as a formula is neutralized (CA-REL-008)', function (string $typed, string $written) use ($csv): void {
    expect($csv([new ReportColumn('Paciente')], [new ReportLine([$typed])]))->toBe("\xEF\xBB\xBFPaciente\r\n{$written}\r\n");
})->with([
    ['=1+1', "'=1+1"],
    ['+55 11', "'+55 11"],
    ['-Ana', "'-Ana"],
    ['@SOMA(A1)', "'@SOMA(A1)"],
    [' =1+1', "' =1+1"],
    ["\t=1+1", "'\t=1+1"],
    ["\r=1+1", "\"'\r=1+1\""],
    ['Ana = Bia', 'Ana = Bia'],
    ['=HYPERLINK("x";"y")', '"\'=HYPERLINK(""x"";""y"")"'],
]);

test('RN-REL-012: a cell with the separator, quotes or a line break goes in quotes', function (string $typed, string $written) use ($csv): void {
    expect($csv([new ReportColumn('Paciente')], [new ReportLine([$typed])]))->toBe("\xEF\xBB\xBFPaciente\r\n{$written}\r\n");
})->with([['Ana; Bia', '"Ana; Bia"'], ['Ana "Nina"', '"Ana ""Nina"""'], ["Ana\nBia", "\"Ana\nBia\""]]);

test('RN-REL-012: the details are the last column, neutralized too, empty in a line without them', function () use ($csv): void {
    expect($csv([new ReportColumn('Paciente')], [new ReportLine(['Ana'], '=2 × Resina'), new ReportLine(['Bia'], null, 'Total: R$ 1,00')], 'Itens'))
        ->toBe("\xEF\xBB\xBFPaciente;Itens\r\nAna;'=2 × Resina\r\nBia;\r\n");
});
