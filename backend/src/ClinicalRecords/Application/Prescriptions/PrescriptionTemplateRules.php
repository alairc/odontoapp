<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Prescriptions;

use OdontoApp\Catalog\Contracts\Permissions as CatalogPermissions;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionTemplateRepository;
use OdontoApp\ClinicalRecords\Domain\Prescriptions\PrescriptionUse;
use OdontoApp\ClinicalRecords\Domain\ValueObject\PrescriptionText;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What creating and changing a prescription template check, all at once
 * (RN-GER-008): the name, unique in the clinic; the use, Internal or External;
 * and the size of every text (RN-PRO-040, D-085).
 *
 * The templates are managed with catalog.manage (PRD-001 §2.3), owned by the
 * Catalog module, as the other templates of the record (T-196).
 */
final readonly class PrescriptionTemplateRules
{
    public const string MANAGE = CatalogPermissions::CATALOG_MANAGE;

    public function __construct(private PrescriptionTemplateRepository $templates) {}

    /**
     * @throws DomainException VALIDATION_FAILED with every broken field
     */
    public function validate(Uuid $templateId, PrescriptionTemplateInput $input): PrescriptionTemplateFields
    {
        $violations = new Violations;
        $name = $violations->collect('name', static fn (): PrescriptionText => PrescriptionText::name($input->name ?? ''));

        if ($name instanceof PrescriptionText && $this->templates->nameTaken($name->key(), $templateId)) {
            $violations->add(new Violation('PRESCRIPTION_TEMPLATE_DUPLICATED', 'Já existe um modelo de receita com este nome.', 'name'));
        }

        $use = PrescriptionUse::tryFrom($input->use ?? '');

        if ($use === null) {
            $violations->add(new Violation('PRESCRIPTION_USE_INVALID', 'Escolha uso interno ou externo.', 'use'));
        }

        $concentration = $violations->collect('concentration', static fn (): ?PrescriptionText => PrescriptionText::optionalLine($input->concentration));
        $presentation = $violations->collect('presentation', static fn (): ?PrescriptionText => PrescriptionText::optionalLine($input->presentation));
        $posology = $violations->collect('posology', static fn (): ?PrescriptionText => PrescriptionText::optionalText($input->posology));
        $description = $violations->collect('description', static fn (): ?PrescriptionText => PrescriptionText::optionalText($input->description));

        $violations->throwIfAny();

        /** @var PrescriptionText $name */
        /** @var PrescriptionUse $use */
        return new PrescriptionTemplateFields($name, $use, $concentration, $presentation, $posology, $description);
    }
}
