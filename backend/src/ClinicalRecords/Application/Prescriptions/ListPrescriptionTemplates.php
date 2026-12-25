<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplate;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplateRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The prescription templates of the clinic, by name (RN-PRO-040).
 *
 * @phpstan-import-type PrescriptionTemplateData from PrescriptionTemplateView
 */
#[NoPermissionRequired(reason: 'Templates are texts of the clinic, with no patient data: whoever writes prescriptions and whoever manages the catalog reads them (T-196, T-233).')]
final readonly class ListPrescriptionTemplates
{
    public function __construct(private PrescriptionTemplateRepository $templates) {}

    /**
     * @return list<PrescriptionTemplateData>
     */
    public function handle(): array
    {
        return array_map(static fn (PrescriptionTemplate $template): array => PrescriptionTemplateView::of($template), $this->templates->all());
    }
}
