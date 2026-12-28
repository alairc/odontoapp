<?php

declare(strict_types=1);

namespace OdontoApp\Receivables\Application\Receipts\Port;

use OdontoApp\Receivables\Application\Receipts\ReceiptSheet;
use OdontoApp\Shared\Domain\Document\PaperSize;

/**
 * Builds the whole HTML of a receipt, CSS and images inline, for the
 * DocumentRenderer (ADR-0008 §3). Every text is escaped.
 */
interface ReceiptSheets
{
    public function receipt(ReceiptSheet $sheet, PaperSize $paper): string;
}
