<?php

declare(strict_types=1);

namespace OdontoApp\TreatmentPlans\Infrastructure\Documents;

use Illuminate\Contracts\View\Factory;
use OdontoApp\Shared\Domain\Document\PaperSize;
use OdontoApp\TreatmentPlans\Application\Documents\Port\QuoteSheets;
use OdontoApp\TreatmentPlans\Application\Documents\QuoteSheet;

/** The PDF of a plan as a Blade template of the module, on the shared layout of the documents (ADR-0008 §3). */
final readonly class BladeQuoteSheets implements QuoteSheets
{
    public const string VIEWS = 'plan-documents';

    public function __construct(private Factory $views) {}

    public function quote(QuoteSheet $sheet, PaperSize $paper): string
    {
        return $this->views->make(self::VIEWS.'::quote', [
            'sheet' => $sheet,
            'paper' => $paper,
            'letterhead' => $sheet->letterhead,
            'placeAndDate' => $sheet->placeAndDate,
        ])->render();
    }
}
