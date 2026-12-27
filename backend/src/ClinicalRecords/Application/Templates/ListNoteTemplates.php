<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Templates;

use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
use OdontoApp\Shared\Application\Authorization\NoPermissionRequired;

/**
 * The evolution template categories of the clinic, by name, each with its
 * phrases in order (RN-PRO-003).
 *
 * @phpstan-import-type NoteTemplateData from NoteTemplateView
 */
#[NoPermissionRequired(reason: 'Templates are texts of the clinic, with no patient data: whoever writes evolutions and whoever manages the catalog reads them (T-196).')]
final readonly class ListNoteTemplates
{
    public function __construct(private NoteTemplateRepository $templates) {}

    /**
     * @return list<NoteTemplateData>
     */
    public function handle(): array
    {
        return array_map(static fn (NoteTemplateCategory $category): array => NoteTemplateView::of($category), $this->templates->all());
    }
}
