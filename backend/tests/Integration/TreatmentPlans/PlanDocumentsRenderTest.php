<?php

declare(strict_types=1);

use OdontoApp\Receivables\Application\Receipts\Port\ReceiptSheets;
use OdontoApp\Receivables\Application\Receipts\ReceiptSheet;
use OdontoApp\Receivables\Infrastructure\Documents\BladeReceiptSheets;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\Letterhead;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\TreatmentPlans\Application\Documents\Port\QuoteSheets;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteInstallment;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteLine;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteSheet;
use OdontoApp\TreatmentPlans\Infrastructure\Documents\BladeQuoteSheets;
use Tests\Support\ClinicalRecords\ExamFileInput;

/*
 * The PDF of a plan and the receipt rendered by the Gotenberg of the Compose
 * (ADR-0008, RN-PLA-022, RN-FIN-016): a usual quote and a receipt fit one
 * page, in A5 and in A4; a quote with many items goes on to the next page.
 */

mutates(BladeQuoteSheets::class, BladeReceiptSheets::class);

function planDocumentPages(string $pdf): int
{
    return preg_match_all('/\/Type\s*\/Page(?!s)/', $pdf);
}

function planDocumentLetterhead(): Letterhead
{
    return new Letterhead('Clínica Sorriso Vivo', 'Rua das Flores, 120, sala 3 - Centro - Curitiba/PR - CEP 80010-000', '(41) 3000-1234', 'data:image/png;base64,'.base64_encode(ExamFileInput::png()));
}

function quoteSheet(int $items): QuoteSheet
{
    return new QuoteSheet(
        planDocumentLetterhead(),
        'ORÇAMENTO',
        '2026-014',
        'Mariana Lopes',
        '24/12/2026',
        'Maria Teles · CRO-PR 12345',
        array_map(static fn (int $n): QuoteLine => new QuoteLine("Restauração em resina {$n}", 'Dentes 26, 27 · faces M, O/I', 2, 'R$ 150,00', 'R$ 300,00', $n === 2), range(1, $items)),
        'R$ 900,00',
        'Desconto (10%)',
        'R$ 90,00',
        'R$ 810,00',
        'Condições de pagamento propostas',
        array_map(static fn (int $n): QuoteInstallment => new QuoteInstallment("{$n}ª", '10/0'.$n.'/2027', 'R$ 270,00', 'Cartão de crédito', false), [1, 2, 3]),
        null,
        'Validade: 30 dias, até 23/01/2027.',
        "Retorno em 6 meses.\nEvitar café nas primeiras 48 horas.",
        'Curitiba, 24/12/2026',
    );
}

test('RN-PLA-022: a quote with three items, installments and notes fits one page in A5 and in A4', function (PaperSize $paper): void {
    $pdf = app(DocumentRenderer::class)->render(app(QuoteSheets::class)->quote(quoteSheet(3), $paper), $paper);

    expect($pdf)->toStartWith('%PDF-')
        ->and(planDocumentPages($pdf))->toBe(1);
})->with([PaperSize::A5, PaperSize::A4]);

test('RN-PLA-022: a quote with forty items goes on to the next pages', function (): void {
    $pdf = app(DocumentRenderer::class)->render(app(QuoteSheets::class)->quote(quoteSheet(40), PaperSize::A5), PaperSize::A5);

    expect(planDocumentPages($pdf))->toBeGreaterThan(1);
});

test('RN-FIN-016: a receipt, with the guardian of a minor, fits one page in A5 and in A4', function (PaperSize $paper): void {
    $sheet = new ReceiptSheet(
        planDocumentLetterhead(),
        'R$ 50,30',
        'Recebemos de Mariana Lopes, CPF 390.533.447-05, a quantia de R$ 50,30 (cinquenta reais e trinta centavos), referente ao plano de tratamento nº 2026-014, parcela 2 de 3, paga em 26/12/2026 por Cartão de débito.',
        'Paciente menor de idade. Responsável legal: Juliana Prado, CPF 111.444.777-35.',
        'Clínica Sorriso Vivo',
        'Clínica Sorriso Vivo Ltda. · CNPJ 11.222.333/0001-81',
        'Curitiba, 26/12/2026',
    );

    $pdf = app(DocumentRenderer::class)->render(app(ReceiptSheets::class)->receipt($sheet, $paper), $paper);

    expect($pdf)->toStartWith('%PDF-')
        ->and(planDocumentPages($pdf))->toBe(1);
})->with([PaperSize::A5, PaperSize::A4]);
