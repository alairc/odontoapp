<?php

declare(strict_types=1);

namespace OdontoApp\Shared\Application\Documents;

use OdontoApp\Shared\Domain\Document\PageOrientation;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\Shared\Domain\Error\DomainException;

/**
 * Port to the PDF renderer (ADR-0008 §1). Modules build the whole HTML, with
 * its CSS and images inline (no external resource is ever loaded, ADR-0008 §3),
 * and get the PDF bytes back. The PDF is not stored (ADR-0008 §4).
 */
interface DocumentRenderer
{
    /**
     * @param  string  $html  a complete HTML document, CSS and images inline (data: URIs)
     * @return string the bytes of the PDF
     *
     * @throws DomainException DOCUMENT_RENDERER_UNAVAILABLE (503) when the renderer fails or does not answer
     */
    public function render(string $html, PaperSize $paperSize, PageOrientation $orientation = PageOrientation::Portrait): string;
}
