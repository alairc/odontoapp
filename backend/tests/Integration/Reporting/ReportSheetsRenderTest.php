<?php

declare(strict_types=1);

use OdontoApp\Reporting\Application\Export\Port\ReportSheets;
use OdontoApp\Reporting\Application\Export\ReportSheet;
use OdontoApp\Reporting\Infrastructure\Documents\BladeReportSheets;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\Letterhead;
use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Document\PaperSize;
use Tests\Support\ClinicalRecords\ExamFileInput;

/* The PDF of a report rendered by the Gotenberg of the Compose (ADR-0008, RN-REL-010), up to its 1,000 lines. */

mutates(BladeReportSheets::class);

$sheet = static fn (int $lines, string $name = 'Mariana Lopes'): ReportSheet => new ReportSheet(
    new Letterhead('Clínica Sorriso Vivo', 'Rua das Flores, 120 - Centro - Curitiba/PR - CEP 80010-000', '(41) 3000-1234', 'data:image/png;base64,'.base64_encode(ExamFileInput::png())),
    'Inadimplentes',
    'Maria Teles',
    '28/12/2026 às 10:00',
    ['Responsável' => 'Clínica inteira', 'Tabela' => 'Todas'],
    array_map(static fn (string $label): array => ['label' => $label, 'numeric' => $label === 'Vencido', 'whole' => in_array($label, ['CPF', 'Celular', 'Plano'], true)], ['Paciente', 'CPF', 'Celular', 'Plano', 'Responsável', 'Tabela', 'Vencido']),
    array_map(static fn (int $n): array => [
        'cells' => [$name, '***.982.247-**', '(11) 98765-4321', "2026-{$n}", 'Maria Teles', 'Convênio Sorriso', 'R$ 1.234,56'],
        'detail' => 'Parcela 1, venceu em 27/11/2026 (30 dias): R$ 1.234,56, PIX',
        'subtotal' => $n % 2 === 0 ? 'Total de Mariana Lopes: R$ 2.469,12' : null,
    ], $lines === 0 ? [] : range(1, $lines)),
    ['Total em atraso' => 'R$ 1.234,56'],
    ['Por forma' => [['label' => 'PIX', 'value' => 'R$ 1.234,56']]],
    'Uma observação.',
);
$pages = static fn (string $pdf): int => (int) preg_match_all('/\/Type\s*\/Page(?!s)/', $pdf);

test('RN-REL-010: a short report fits one page in both orientations, and an empty one too', function (PageOrientation $orientation, int $lines) use ($sheet, $pages): void {
    $pdf = app(DocumentRenderer::class)->render(app(ReportSheets::class)->report($sheet($lines)), PaperSize::A4, $orientation);

    expect($pdf)->toStartWith('%PDF-')->and($pages($pdf))->toBe(1);
})->with([[PageOrientation::Portrait, 5], [PageOrientation::Landscape, 5], [PageOrientation::Portrait, 0]]);

test('RN-REL-010: the most lines a PDF holds come out within the time of the renderer', function () use ($sheet, $pages): void {
    $pdf = app(DocumentRenderer::class)->render(app(ReportSheets::class)->report($sheet(1_000)), PaperSize::A4);

    expect($pages($pdf))->toBeGreaterThan(20);
});

test('RN-REL-010: a name typed as HTML prints as text', function () use ($sheet): void {
    expect(app(ReportSheets::class)->report($sheet(1, '<script>x</script>')))->toContain('&lt;script&gt;x')->not->toContain('<script>');
});
