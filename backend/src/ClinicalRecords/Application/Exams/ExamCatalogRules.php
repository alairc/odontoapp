<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Application\Exams;

use OdontoApp\Catalog\Contracts\Permissions as CatalogPermissions;
use OdontoApp\ClinicalRecords\Domain\Exams\ExamGroupRepository;
use OdontoApp\ClinicalRecords\Domain\ValueObject\CatalogName;
use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\Error\Violation;
use OdontoApp\Shared\Domain\Error\Violations;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/**
 * What the exam catalog checks before a change (RN-PRO-020, D-082), as
 * VALIDATION_FAILED with the field. The catalog is managed with
 * catalog.manage, owned by the Catalog module (Catalog\Contracts\Permissions,
 * T-079, T-196).
 */
final readonly class ExamCatalogRules
{
    public const string MANAGE = CatalogPermissions::CATALOG_MANAGE;

    public function __construct(private ExamGroupRepository $groups) {}

    /**
     * A group name, unique in the clinic.
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public function groupName(Uuid $groupId, ?string $name): CatalogName
    {
        $violations = new Violations;
        $groupName = $violations->collect('name', static fn (): CatalogName => CatalogName::group($name ?? ''));

        if ($groupName instanceof CatalogName && $this->groups->nameTaken($groupName->key(), $groupId)) {
            $violations->add(new Violation('EXAM_GROUP_DUPLICATED', 'Já existe um grupo com este nome.', 'name'));
        }

        $violations->throwIfAny();

        /** @var CatalogName $groupName */
        return $groupName;
    }

    /**
     * An exam name, 5 to 200 characters (RN-PRO-020).
     *
     * @throws DomainException VALIDATION_FAILED
     */
    public function examName(?string $name): CatalogName
    {
        $violations = new Violations;
        $examName = $violations->collect('name', static fn (): CatalogName => CatalogName::exam($name ?? ''));
        $violations->throwIfAny();

        /** @var CatalogName $examName */
        return $examName;
    }
}
