<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Infrastructure\Documents;

use Illuminate\Contracts\View\Factory;
use OdontoApp\ClinicalRecords\Application\Documents\CertificateSheet;
use OdontoApp\ClinicalRecords\Application\Documents\ExamRequestSheet;
use OdontoApp\ClinicalRecords\Application\Documents\Port\DocumentSheets;
use OdontoApp\ClinicalRecords\Application\Documents\PrescriptionSheet;
use OdontoApp\Shared\Domain\Document\PaperSize;

/**
 * The clinical documents as Blade templates of the module (ADR-0008 §3),
 * laid out as the accepted prototypes AtestadoImpressao and ReceitaImpressao
 * (D-079). The A4 sheet is the A5 one, scaled (RN-PRO-045).
 */
final readonly class BladeDocumentSheets implements DocumentSheets
{
    public const string VIEWS = 'clinical-documents';

    public function __construct(private Factory $views) {}

    public function certificate(CertificateSheet $sheet, PaperSize $paper): string
    {
        return $this->views->make(self::VIEWS.'::certificate', ['sheet' => $sheet, 'paper' => $paper])->render();
    }

    public function examRequest(ExamRequestSheet $sheet, PaperSize $paper): string
    {
        return $this->views->make(self::VIEWS.'::exam-request', ['sheet' => $sheet, 'paper' => $paper])->render();
    }

    public function prescription(PrescriptionSheet $sheet, PaperSize $paper): string
    {
        return $this->views->make(self::VIEWS.'::prescription', ['sheet' => $sheet, 'paper' => $paper])->render();
    }
}
