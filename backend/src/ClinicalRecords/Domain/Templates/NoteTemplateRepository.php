<?php

declare(strict_types=1);

namespace OdontoApp\ClinicalRecords\Domain\Templates;

use OdontoApp\Shared\Domain\Error\DomainException;
use OdontoApp\Shared\Domain\ValueObject\Uuid;

/** The evolution template categories of the current clinic (RN-PRO-003). */
interface NoteTemplateRepository
{
    /**
     * @throws DomainException TEMPLATE_CATEGORY_NOT_FOUND (404)
     */
    public function get(Uuid $id): NoteTemplateCategory;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function save(NoteTemplateCategory $category): void;

    /**
     * @throws DomainException VERSION_CONFLICT when another write came first
     */
    public function remove(NoteTemplateCategory $category): void;

    /**
     * Every category with its phrases, by name.
     *
     * @return list<NoteTemplateCategory>
     */
    public function all(): array;

    /** Whether another category of the clinic has this name key (TemplateText::key()). */
    public function nameTaken(string $key, Uuid $except): bool;
}
