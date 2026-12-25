<?php

declare(strict_types=1);

namespace Tests\Support\Documents;

use OdontoApp\Shared\Application\Documents\DocumentRenderer;
use OdontoApp\Shared\Application\Documents\PageOrientation;
use OdontoApp\Shared\Domain\ValueObject\PaperSize;

/**
 * Fake renderer for the use cases (ADR-0008, conformity): keeps what it was
 * asked to render, so a test checks the HTML (CRO, sections, CA-PRO-004), and
 * answers a tiny PDF.
 */
final class RecordingDocumentRenderer implements DocumentRenderer
{
    public const string PDF = "%PDF-1.4\n% fake\n";

    /** @var list<array{html: string, paper: PaperSize, orientation: PageOrientation}> */
    public array $rendered = [];

    public function render(string $html, PaperSize $paperSize, PageOrientation $orientation = PageOrientation::Portrait): string
    {
        $this->rendered[] = ['html' => $html, 'paper' => $paperSize, 'orientation' => $orientation];

        return self::PDF;
    }

    public function lastHtml(): string
    {
        return $this->rendered === [] ? '' : $this->rendered[array_key_last($this->rendered)]['html'];
    }
}
