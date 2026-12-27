<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Documents\Port;

use OdontoApp\ClinicalRecords\Application\Documents\CertificateSheet;
use OdontoApp\ClinicalRecords\Application\Documents\ExamRequestSheet;
use OdontoApp\ClinicalRecords\Application\Documents\PrescriptionSheet;
use OdontoApp\Shared\Domain\Document\PaperSize;

/**
 * Builds the whole HTML of a clinical document, CSS and images inline, for
 * the DocumentRenderer (ADR-0008 §3). Every text is escaped.
 */
interface DocumentSheets
{
    public function certificate(CertificateSheet $sheet, PaperSize $paper): string;

    public function examRequest(ExamRequestSheet $sheet, PaperSize $paper): string;

    public function prescription(PrescriptionSheet $sheet, PaperSize $paper): string;
}
