<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Infrastructure\Documents;

use Illuminate\Http\Client\Factory;
use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\PageOrientation;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\PaperSize;
use RuntimeException;
use Throwable;

/**
 * DocumentRenderer over the Gotenberg of the Compose (ADR-0008 §2): Chromium
 * turns the HTML into a PDF. The container reaches nothing but its own
 * network, and Chromium refuses every URL, so only what comes inline prints.
 */
final readonly class GotenbergDocumentRenderer implements DocumentRenderer
{
    public const string ROUTE = '/forms/chromium/convert/html';

    /** Same margins on every page and paper (T-230); the templates lay out inside them. */
    public const string MARGIN = '10mm';

    public function __construct(
        private Factory $http,
        private string $url,
        private int $timeoutSeconds,
    ) {}

    public function render(string $html, PaperSize $paperSize, PageOrientation $orientation = PageOrientation::Portrait): string
    {
        try {
            $response = $this->http
                ->timeout($this->timeoutSeconds)
                ->connectTimeout(3)
                ->attach('files', $html, 'index.html', ['Content-Type' => 'text/html; charset=utf-8'])
                ->post(rtrim($this->url, '/').self::ROUTE, [
                    'paperSize' => $paperSize->value,
                    'landscape' => $orientation === PageOrientation::Landscape ? 'true' : 'false',
                    'printBackground' => 'true',
                    'marginTop' => self::MARGIN,
                    'marginBottom' => self::MARGIN,
                    'marginLeft' => self::MARGIN,
                    'marginRight' => self::MARGIN,
                ]);
        } catch (Throwable $e) {
            throw self::unavailable($e);
        }

        $pdf = $response->body();

        if (! $response->successful() || ! str_starts_with($pdf, '%PDF-')) {
            throw self::unavailable(new RuntimeException("Gotenberg answered {$response->status()}: ".mb_substr($pdf, 0, 300)));
        }

        return $pdf;
    }

    private static function unavailable(Throwable $cause): DomainException
    {
        return DomainException::unavailable('DOCUMENT_RENDERER_UNAVAILABLE', 'Não foi possível gerar o PDF agora. Tente de novo em instantes.', $cause);
    }
}
