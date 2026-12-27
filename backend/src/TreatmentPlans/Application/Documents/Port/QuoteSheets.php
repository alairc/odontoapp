<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Application\Documents\Port;

use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteSheet;

/**
 * Builds the whole HTML of the PDF of a plan, CSS and images inline, for the
 * DocumentRenderer (ADR-0008 §3). Every text is escaped.
 */
interface QuoteSheets
{
    public function quote(QuoteSheet $sheet, PaperSize $paper): string;
}
