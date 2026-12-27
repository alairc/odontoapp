<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Infrastructure\Documents;

use Illuminate\Contracts\View\Factory;
use OdontoApp\Receivables\Application\Receipts\Port\ReceiptSheets;
use OdontoApp\Receivables\Application\Receipts\ReceiptSheet;
use OdontoApp\Shared\Domain\Document\PaperSize;

/** The receipt as a Blade template of the module, on the shared layout of the documents (ADR-0008 §3). */
final readonly class BladeReceiptSheets implements ReceiptSheets
{
    public const string VIEWS = 'receivables-documents';

    public function __construct(private Factory $views) {}

    public function receipt(ReceiptSheet $sheet, PaperSize $paper): string
    {
        return $this->views->make(self::VIEWS.'::receipt', [
            'sheet' => $sheet,
            'paper' => $paper,
            'letterhead' => $sheet->letterhead,
            'placeAndDate' => $sheet->placeAndDate,
        ])->render();
    }
}
