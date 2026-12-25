<?php

declare(strict_types=1);

use OdontoApp\ClinicalRecords\Application\Documents\CertificateSheet;
use OdontoApp\ClinicalRecords\Application\Documents\ExamRequestSheet;
use OdontoApp\ClinicalRecords\Application\Documents\Letterhead;
use OdontoApp\ClinicalRecords\Application\Documents\Port\DocumentSheets;
use OdontoApp\ClinicalRecords\Application\Documents\PrescriptionSheet;
use OdontoApp\ClinicalRecords\Application\Documents\PrintedItem;
use OdontoApp\ClinicalRecords\Application\Documents\Signature;
use OdontoApp\ClinicalRecords\Infrastructure\Documents\BladeDocumentSheets;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Domain\Document\PaperSize;
use Tests\Support\ClinicalRecords\ExamFileInput;

/*
 * The sheets of the clinical documents rendered by the Gotenberg of the
 * Compose (ADR-0008, RN-PRO-045): a usual certificate, prescription or exam
 * request fits one page, in A5 and in A4; a long one goes on to the next page.
 */

mutates(BladeDocumentSheets::class);

/** How many pages a PDF has. */
function sheetPages(string $pdf): int
{
    return preg_match_all('/\/Type\s*\/Page(?!s)/', $pdf);
}

function sheetLetterhead(): Letterhead
{
    $logo = 'data:image/png;base64,'.base64_encode(ExamFileInput::png());

    return new Letterhead('Clínica Sorriso Vivo', 'Rua das Flores, 120, sala 3 - Centro - Curitiba/PR - CEP 80010-000', '(41) 3000-1234', $logo);
}

function certificateSheet(): CertificateSheet
{
    return new CertificateSheet(
        sheetLetterhead(),
        'Atesto, para fins trabalhistas, que Mariana Lopes esteve em meu consultório em 23/12/2026, das 08:30 às 10:00, para tratamento odontológico. O(a) paciente deverá ficar afastado(a) de suas atividades por 2 dias, a partir de 23/12/2026. CID: K08.1.',
        true,
        Signature::of('Maria Teles', '12345', 'PR'),
        'Curitiba, 24/12/2026',
    );
}

/** @param list<string> $exams */
function examRequestSheet(array $exams, ?string $note): ExamRequestSheet
{
    return new ExamRequestSheet(sheetLetterhead(), 'Mariana Lopes', '22/12/2026', $exams, $note, Signature::of('Rafael Couto', '54321', 'PR'), 'Curitiba, 22/12/2026');
}

test('RN-PRO-045: the certificate, with the ICD consent line, fits one page in A5 and in A4', function (PaperSize $paper): void {
    $pdf = app(DocumentRenderer::class)->render(app(DocumentSheets::class)->certificate(certificateSheet(), $paper), $paper);

    expect($pdf)->toStartWith('%PDF-')
        ->and(sheetPages($pdf))->toBe(1);
})->with([PaperSize::A5, PaperSize::A4]);

test('RN-PRO-022: an exam request with a few exams and a note fits one page in A5 and in A4', function (PaperSize $paper): void {
    $sheet = examRequestSheet(['Radiografia panorâmica', 'Radiografia periapical', 'Tomografia computadorizada de feixe cônico'], "Região do 36.\nTrazer a radiografia anterior.");

    $pdf = app(DocumentRenderer::class)->render(app(DocumentSheets::class)->examRequest($sheet, $paper), $paper);

    expect(sheetPages($pdf))->toBe(1);
})->with([PaperSize::A5, PaperSize::A4]);

test('RN-PRO-022: a request with the most exams goes on to the next page instead of being cut', function (): void {
    $exams = array_map(static fn (int $n): string => "Exame complementar número {$n}", range(1, 50));

    $pdf = app(DocumentRenderer::class)->render(app(DocumentSheets::class)->examRequest(examRequestSheet($exams, null), PaperSize::A5), PaperSize::A5);

    expect(sheetPages($pdf))->toBeGreaterThan(1);
});

/** @param list<PrintedItem> $internal */
function prescriptionSheet(array $internal, ?string $guidance): PrescriptionSheet
{
    $external = [new PrintedItem('Digluconato de clorexidina 0,12%, Solução para bochecho', 'Bochechar 15 ml por 1 minuto, 2 vezes ao dia, por 7 dias. Não engolir.')];

    return new PrescriptionSheet(sheetLetterhead(), 'Mariana Lopes', '24/12/2026', $internal, $external, $guidance, Signature::of('Maria Teles', '12345', 'PR'), 'Curitiba, 24/12/2026');
}

test('RN-PRO-042: a prescription with both uses and the guidance fits one page in A5 and in A4', function (PaperSize $paper): void {
    $sheet = prescriptionSheet([
        new PrintedItem('Dipirona 500 mg, Comprimido', 'Tomar 1 comprimido a cada 6 horas, se dor, por até 3 dias.'),
        new PrintedItem('Ibuprofeno 600 mg, Comprimido', "Tomar 1 comprimido a cada 8 horas, por 3 dias.\nApós as refeições."),
    ], 'Evitar alimentos muito quentes nas primeiras 24 horas.');

    $pdf = app(DocumentRenderer::class)->render(app(DocumentSheets::class)->prescription($sheet, $paper), $paper);

    expect($pdf)->toStartWith('%PDF-')
        ->and(sheetPages($pdf))->toBe(1);
})->with([PaperSize::A5, PaperSize::A4]);

test('RN-PRO-042: a prescription with the most items goes on to the next page instead of being cut', function (): void {
    $items = array_map(static fn (int $n): PrintedItem => new PrintedItem("Medicamento {$n} 500 mg, Comprimido", 'Tomar 1 comprimido a cada 8 horas, por 5 dias.'), range(1, 29));

    $pdf = app(DocumentRenderer::class)->render(app(DocumentSheets::class)->prescription(prescriptionSheet($items, null), PaperSize::A5), PaperSize::A5);

    expect(sheetPages($pdf))->toBeGreaterThan(1);
});
