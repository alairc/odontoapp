<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplate;

/**
 * A prescription template as the API shows it.
 *
 * @phpstan-type PrescriptionTemplateData array{id: string, name: string, use: string, concentration: ?string, presentation: ?string, posology: ?string, description: ?string, version: int}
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
            'version' => $template->version(),
        ];
    }
}
