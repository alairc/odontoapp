<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Templates;

use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateCategory;
use OdontoApp\ClinicalRecords\Domain\ValueObject\TemplateText;

/**
 * A category of evolution templates as the API shows it.
 *
 * @phpstan-type NoteTemplateData array{id: string, name: string, phrases: list<string>, version: int}
 */
final class NoteTemplateView
{
    /**
     * @return NoteTemplateData
     */
    public static function of(NoteTemplateCategory $category): array
    {
        return [
            'id' => $category->id()->value,
            'name' => $category->name()->value,
            'phrases' => array_map(static fn (TemplateText $phrase): string => $phrase->value, $category->phrases()),
            'version' => $category->version(),
        ];
    }
}
