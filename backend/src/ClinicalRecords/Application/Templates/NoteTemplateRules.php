<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Templates;

use OdontoApp\Catalog\Contracts\Permissions as CatalogPermissions;
use OdontoApp\ClinicalRecords\Domain\Templates\NoteTemplateRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\TemplateText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What creating and changing a category check, all at once (RN-GER-008): the
 * name, unique in the clinic, and each phrase (RN-PRO-003).
 *
 * The templates are managed with catalog.manage (RN-PRO-003), owned by the
 * Catalog module (Catalog\Contracts\Permissions, T-079, T-196).
 */
final readonly class NoteTemplateRules
{
    public const string MANAGE = CatalogPermissions::CATALOG_MANAGE;

    public function __construct(private NoteTemplateRepository $templates) {}

    /**
     * @param  list<mixed>  $phrases
     * @return array{TemplateText, list<TemplateText>}
     *
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function validate(Uuid $categoryId, ?string $name, array $phrases): array
    {
        $violations = new Violations;
        $categoryName = $violations->collect('name', static fn (): TemplateText => TemplateText::categoryName($name ?? ''));

        if ($categoryName instanceof TemplateText && $this->templates->nameTaken($categoryName->key(), $categoryId)) {
            $violations->add(new Violation('TEMPLATE_CATEGORY_DUPLICATED', 'Já existe uma categoria com este nome.', 'name'));
        }

        $texts = [];

        foreach ($phrases as $index => $phrase) {
            $text = $violations->collect("phrases.{$index}", static fn (): TemplateText => TemplateText::phrase(is_string($phrase) ? $phrase : ''));

            if ($text instanceof TemplateText) {
                $texts[] = $text;
            }
        }

        $violations->throwIfAny();

        /** @var TemplateText $categoryName */
        return [$categoryName, $texts];
    }
}
