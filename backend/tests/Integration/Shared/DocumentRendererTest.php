<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\PageOrientation;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Infrastructure\Documents\GotenbergDocumentRenderer;

/*
 * The PDF adapter against the Gotenberg of the Compose (ADR-0008 §2). A page
 * is measured by the MediaBox of the PDF, in points (1 mm = 72 / 25.4 pt).
 */

mutates(GotenbergDocumentRenderer::class);

function documentHtml(string $body = '<p>Receita de Mariana Lopes</p>'): string
{
    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><title>Documento</title>'
        .'<style>body { font-family: sans-serif; }</style></head><body>'.$body.'</body></html>';
}

/** @return array{0: float, 1: float} width and height of the first page, in points */
function pageSize(string $pdf): array
{
    expect(preg_match('/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $match))->toBe(1);

    return [(float) $match[1], (float) $match[2]];
}

function points(float $millimetres): float
{
    return $millimetres * 72 / 25.4;
}

test('ADR-0008: the renderer is the Gotenberg of the Compose', function (): void {
    expect(app(DocumentRenderer::class))->toBeInstanceOf(GotenbergDocumentRenderer::class)
        ->and(config('documents.gotenberg.url'))->toBe('http://gotenberg:3000');
});

test('RN-PRO-045: an A5 document is a valid PDF on an A5 portrait page (148 × 210 mm)', function (): void {
    $pdf = app(DocumentRenderer::class)->render(documentHtml(), PaperSize::A5);

    [$width, $height] = pageSize($pdf);
    expect($pdf)->toStartWith('%PDF-')
        ->and($width)->toEqualWithDelta(points(148), 1.0)
        ->and($height)->toEqualWithDelta(points(210), 1.0);
});

test('RN-PRO-045: an A4 document is on an A4 portrait page (210 × 297 mm)', function (): void {
    [$width, $height] = pageSize(app(DocumentRenderer::class)->render(documentHtml(), PaperSize::A4));

    expect($width)->toEqualWithDelta(points(210), 1.0)
        ->and($height)->toEqualWithDelta(points(297), 1.0);
});

test('ADR-0008: a landscape page swaps width and height (reports, D-051)', function (): void {
    [$width, $height] = pageSize(app(DocumentRenderer::class)->render(documentHtml(), PaperSize::A4, PageOrientation::Landscape));

    expect($width)->toEqualWithDelta(points(297), 1.0)
        ->and($height)->toEqualWithDelta(points(210), 1.0);
});

test('ADR-0008: an inline image (data: URI, as the clinic logo) renders', function (): void {
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    $pdf = app(DocumentRenderer::class)->render(documentHtml('<img alt="Logotipo" src="data:image/png;base64,'.$png.'">'), PaperSize::A5);

    expect($pdf)->toStartWith('%PDF-')
        ->and($pdf)->toContain('/Image');
});

test('ADR-0008: an external resource does not stop the document from rendering', function (): void {
    $html = documentHtml('<img alt="externa" src="https://example.com/logo.png"><link rel="stylesheet" href="http://nginx/style.css"><p>Clínica Sorriso Vivo</p>');

    expect(app(DocumentRenderer::class)->render($html, PaperSize::A5))->toStartWith('%PDF-');
});

test('ADR-0008: the Gotenberg reaches nothing outside its network: an internet resource fails to load', function (): void {
    // Straight to the Gotenberg, asking it to fail when a resource does not load: 409 proves the
    // resource never came. (A private address is refused earlier, by the --chromium-deny-private-ips
    // filter, which Gotenberg answers without failing; see T-230.)
    $response = Http::attach('files', documentHtml('<img alt="x" src="https://example.com/logo.png">'), 'index.html')
        ->post(config('documents.gotenberg.url').GotenbergDocumentRenderer::ROUTE, ['failOnResourceLoadingFailed' => 'true']);

    expect($response->status())->toBe(409);
});

test('ADR-0008: a renderer that does not answer is DOCUMENT_RENDERER_UNAVAILABLE (503)', function (): void {
    $renderer = new GotenbergDocumentRenderer(app(Factory::class), 'http://127.0.0.1:9', 2);

    expect(fn () => $renderer->render(documentHtml(), PaperSize::A5))->toThrow(function (DomainException $e): void {
        expect($e->errorCode)->toBe('DOCUMENT_RENDERER_UNAVAILABLE')
            ->and($e->kind->httpStatus())->toBe(503)
            ->and($e->getMessage())->toBe('Não foi possível gerar o PDF agora. Tente de novo em instantes.')
            ->and($e->getPrevious())->not->toBeNull();
    });
});

test('ADR-0008: an error answer, or one that is not a PDF, is DOCUMENT_RENDERER_UNAVAILABLE with the status kept', function (int $status, string $body): void {
    Http::fake(['*' => Http::response($body, $status)]);
    $renderer = new GotenbergDocumentRenderer(app(Factory::class), 'http://gotenberg:3000', 2);

    expect(fn () => $renderer->render(documentHtml(), PaperSize::A5))->toThrow(function (DomainException $e) use ($status): void {
        expect($e->errorCode)->toBe('DOCUMENT_RENDERER_UNAVAILABLE')
            ->and($e->getPrevious()?->getMessage())->toStartWith("Gotenberg answered {$status}");
    });
})->with([
    'bad request' => [400, 'Invalid form data'],
    'timeout' => [503, 'Service Unavailable'],
    'not a PDF' => [200, '<html>oops</html>'],
]);

test('ADR-0008: the cause keeps the start of the answer (300 characters), for the log', function (): void {
    Http::fake(['*' => Http::response('Invalid form data: '.str_repeat('x', 400), 400)]);
    $renderer = new GotenbergDocumentRenderer(app(Factory::class), 'http://gotenberg:3000', 2);

    expect(fn () => $renderer->render(documentHtml(), PaperSize::A5))->toThrow(function (DomainException $e): void {
        expect($e->getPrevious()?->getMessage())->toBe('Gotenberg answered 400: Invalid form data: '.str_repeat('x', 281));
    });
});

test('ADR-0008: the request carries the HTML as index.html, the paper, the orientation and the margins', function (PaperSize $paper, PageOrientation $orientation, string $landscape): void {
    Http::fake(['*' => Http::response('%PDF-1.4 fake', 200)]);
    $renderer = new GotenbergDocumentRenderer(app(Factory::class), 'http://gotenberg:3000/', 5);

    expect($renderer->render(documentHtml(), $paper, $orientation))->toBe('%PDF-1.4 fake');

    Http::assertSent(function ($request) use ($paper, $landscape): bool {
        $fields = [];
        foreach ($request->data() as $part) {
            $fields[$part['name']] = $part['contents'];
            if ($part['name'] === 'files') {
                expect($part['filename'] ?? null)->toBe('index.html')
                    ->and($part['headers'] ?? [])->toBe(['Content-Type' => 'text/html; charset=utf-8'])
                    ->and($part['contents'])->toBe(documentHtml());
            }
        }

        return $request->url() === 'http://gotenberg:3000/forms/chromium/convert/html'
            && $request->method() === 'POST'
            && $fields['paperSize'] === $paper->value
            && $fields['landscape'] === $landscape
            && $fields['printBackground'] === 'true'
            && $fields['marginTop'] === '10mm' && $fields['marginBottom'] === '10mm'
            && $fields['marginLeft'] === '10mm' && $fields['marginRight'] === '10mm';
    });
})->with([
    'A5 portrait' => [PaperSize::A5, PageOrientation::Portrait, 'false'],
    'A4 landscape' => [PaperSize::A4, PageOrientation::Landscape, 'true'],
]);
