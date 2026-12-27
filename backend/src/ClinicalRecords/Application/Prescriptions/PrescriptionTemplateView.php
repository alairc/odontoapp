<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionItem;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplate;

/**
 * A prescription template as the API shows it, with the item it gives to a
 * prescription (D-085: the description goes into the posology).
 *
 * @phpstan-type PrescriptionTemplateData array{id: string, name: string, use: string, concentration: ?string, presentation: ?string, posology: ?string, description: ?string, as_item: array{medication: string, concentration: string|null, presentation: string|null, posology: string|null, use: string}, version: int}
 */
final class PrescriptionTemplateView
{
    /**
     * @return PrescriptionTemplateData
     */
    public static function of(PrescriptionTemplate $template): array
    {
        return [
            'id' => $template->id()->value,
            'name' => $template->name()->value,
            'use' => $template->use()->value,
            'concentration' => $template->concentration()?->value,
            'presentation' => $template->presentation()?->value,
            'posology' => $template->posology()?->value,
            'description' => $template->description()?->value,
            'as_item' => PrescriptionItem::fromTemplate($template)->toArray(),
            'version' => $template->version(),
        ];
    }
}
